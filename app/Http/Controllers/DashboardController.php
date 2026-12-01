<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\AutomationLog;
use App\Models\CertHealthLog;
use App\Models\Certificate;
use App\Models\Domain;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        $daysParam = $request->input('days', '60');
        $typeFilter = $request->input('type', 'all');
        $view = $request->input('view', 'list');

        $settings = Setting::all()->pluck('value', 'key');
        $thresholdDays = (int) ($settings['acme_renewal_days'] ?? 30);
        $yellow = (int) ($settings['expiry_yellow'] ?? 30);
        $orange = (int) ($settings['expiry_orange'] ?? 20);
        $red = (int) ($settings['expiry_red'] ?? 10);

        $startOfCalendar = Carbon::now()->startOfWeek(Carbon::MONDAY)->startOfDay();

        if ($daysParam === 'all') {
            $endOfCalendar = Carbon::now()->addYears(10)->endOfDay();
            $days = 'all';
        } else {
            $daysInt = in_array((int) $daysParam, [14, 30, 60, 90, 180, 365], true) ? (int) $daysParam : 60;
            $endOfCalendar = Carbon::now()->addDays($daysInt)->endOfDay();
            $days = (string) $daysInt;
        }

        // Latest active ACME certificate per domain (mirrors RenewAcmeCertificates command)
        $latestAcmeIds = Certificate::where('request_type', 'acme')
            ->where('status', 'issued')
            ->whereNull('archived_at')
            ->selectRaw('MAX(id) as id')
            ->groupBy('domain_id')
            ->pluck('id');

        // Get all issued certificates expiring in the selected range
        $query = Certificate::where('status', 'issued')
            ->whereNull('archived_at')
            ->whereBetween('expiry_date', [$startOfCalendar, $endOfCalendar])
            ->with(['domain.tags']);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('domain', function ($dq) use ($search) {
                    $dq->where('name', 'like', "%{$search}%")
                        ->orWhereHas('tags', function ($tq) use ($search) {
                            $tq->where('name', 'like', "%{$search}%");
                        });
                })
                    ->orWhere('thumbprint_sha1', 'like', "%{$search}%")
                    ->orWhere('thumbprint_sha256', 'like', "%{$search}%")
                    ->orWhere('serial_number', 'like', "%{$search}%")
                    ->orWhere('issuer', 'like', "%{$search}%");
            });
        }

        $expiringCerts = $query->get();

        // Get expiring Entra ID secrets/certs
        $entraQuery = \App\Models\EntraAppSecret::with('app.tags')
            ->whereHas('app', function ($q) {
                $q->where('is_enabled', true);
            })
            ->whereBetween('end_date', [$startOfCalendar, $endOfCalendar]);

        if ($search) {
            $entraQuery->whereHas('app', function ($q) use ($search) {
                $q->where('display_name', 'like', "%{$search}%")
                    ->orWhere('app_id', 'like', "%{$search}%")
                    ->orWhereHas('tags', function ($tq) use ($search) {
                        $tq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $expiringEntra = $entraQuery->get();

        // Filter by user access
        $user = Auth::user();
        $expiringCerts = $expiringCerts->filter(function ($cert) use ($user) {
            return $cert->domain && $user->canAccess($cert->domain);
        });

        $expiringEntra = $expiringEntra->filter(function ($secret) use ($user) {
            if (!$secret->app) {
                return false;
            }
            if (empty($user->guid)) {
                return true;
            }
            return $user->hasAccessTo('entra');
        });

        // Compute counts
        $acmeCount = 0;
        $certCount = $expiringCerts->count();
        $entraCount = $expiringEntra->count();

        // Build list items
        $items = collect();

        foreach ($expiringCerts as $cert) {
            $expiry = Carbon::parse($cert->expiry_date);
            $isAcme = ($cert->request_type === 'acme');
            $acmeAction = null;

            if ($isAcme) {
                $acmeCount++;
                $isLatestAcme = $latestAcmeIds->contains($cert->id);
                $acmeAction = $this->getAcmeRenewalAction($cert, $thresholdDays, $isLatestAcme);
            }

            $daysUntilExpiry = (int) Carbon::now()->startOfDay()->diffInDays($expiry->copy()->startOfDay(), false);
            $daysForColor = $expiry->isPast() ? 0 : max(1, $daysUntilExpiry);
            $healthColor = $this->getHealthColor($daysForColor, $yellow, $orange, $red);

            $items->push([
                'type' => 'certificate',
                'sub_type' => $cert->request_type ?? 'manual',
                'id' => $cert->domain_id,
                'cert_id' => $cert->id,
                'name' => $cert->domain->name,
                'detail' => null,
                'tags' => $cert->domain->tags ?? collect(),
                'issuer' => $cert->issuer ?: 'Unknown',
                'expiry_date' => $expiry,
                'date_str' => $expiry->format('Y-m-d'),
                'date_formatted' => $expiry->format('d M Y'),
                'weekday' => $expiry->format('l'),
                'expiry_time' => $expiry->format('H:i'),
                'is_today' => $expiry->isToday(),
                'is_past' => $expiry->isPast(),
                'is_weekend' => $expiry->isWeekend(),
                'days_until_expiry' => $daysUntilExpiry,
                'request_type' => $cert->request_type,
                'is_acme' => $isAcme,
                'acme_action' => $acmeAction,
                'domain_enabled' => (bool) $cert->domain->is_enabled,
                'health_color' => $healthColor,
            ]);
        }

        foreach ($expiringEntra as $secret) {
            $expiry = Carbon::parse($secret->end_date);
            $daysUntilExpiry = (int) Carbon::now()->startOfDay()->diffInDays($expiry->copy()->startOfDay(), false);
            $daysForColor = $expiry->isPast() ? 0 : max(1, $daysUntilExpiry);
            $healthColor = $this->getHealthColor($daysForColor, $yellow, $orange, $red);

            $items->push([
                'type' => 'entra',
                'sub_type' => $secret->type,
                'id' => $secret->app->id,
                'cert_id' => null,
                'name' => $secret->app->display_name,
                'detail' => $secret->display_name ?: ucfirst(str_replace('_', ' ', $secret->type)),
                'tags' => $secret->app->tags ?? collect(),
                'issuer' => 'Microsoft Entra ID',
                'expiry_date' => $expiry,
                'date_str' => $expiry->format('Y-m-d'),
                'date_formatted' => $expiry->format('d M Y'),
                'weekday' => $expiry->format('l'),
                'expiry_time' => $expiry->format('H:i'),
                'is_today' => $expiry->isToday(),
                'is_past' => $expiry->isPast(),
                'is_weekend' => $expiry->isWeekend(),
                'days_until_expiry' => $daysUntilExpiry,
                'request_type' => 'entra',
                'is_acme' => false,
                'acme_action' => null,
                'domain_enabled' => (bool) $secret->app->is_enabled,
                'health_color' => $healthColor,
            ]);
        }

        $items = $items->sortBy('expiry_date')->values();

        $stats = [
            'total' => $items->count(),
            'certificates' => $certCount,
            'acme' => $acmeCount,
            'entra' => $entraCount,
        ];

        // Apply type filter if requested
        if ($typeFilter === 'acme') {
            $items = $items->where('is_acme', true)->values();
        } elseif ($typeFilter === 'cert') {
            $items = $items->where('type', 'certificate')->values();
        } elseif ($typeFilter === 'entra') {
            $items = $items->where('type', 'entra')->values();
        }

        // Build calendar grid if requested
        $calendar = [];
        if ($view === 'calendar') {
            $events = [];
            foreach ($expiringCerts as $cert) {
                $date = Carbon::parse($cert->expiry_date)->format('Y-m-d');
                $events[$date][] = [
                    'type' => 'certificate',
                    'name' => $cert->domain->name,
                    'id' => $cert->domain_id,
                    'expiry_time' => Carbon::parse($cert->expiry_date)->format('H:i'),
                    'color' => '#e1f5fe',
                    'border' => '#3498db',
                ];
            }

            foreach ($expiringEntra as $secret) {
                $date = Carbon::parse($secret->end_date)->format('Y-m-d');
                $events[$date][] = [
                    'type' => 'entra',
                    'name' => $secret->app->display_name . ' (' . ($secret->display_name ?: $secret->type) . ')',
                    'id' => $secret->app->id,
                    'expiry_time' => Carbon::parse($secret->end_date)->format('H:i'),
                    'color' => '#fff3e0',
                    'border' => '#ff9800',
                ];
            }

            $currentDate = $startOfCalendar->copy();
            for ($row = 0; $row < 4; $row++) {
                $week = [];
                for ($col = 0; $col < 7; $col++) {
                    $dateString = $currentDate->format('Y-m-d');
                    $week[] = [
                        'date' => $currentDate->copy(),
                        'is_today' => $currentDate->isToday(),
                        'is_weekend' => $currentDate->isWeekend(),
                        'events' => $events[$dateString] ?? [],
                    ];
                    $currentDate->addDay();
                }
                $calendar[] = $week;
            }
        }

        $recentActivities = $this->getRecentActivities($user, $search);

        return view('dashboard.index', compact(
            'items',
            'stats',
            'search',
            'days',
            'typeFilter',
            'view',
            'calendar',
            'thresholdDays',
            'recentActivities'
        ));
    }

    protected function getRecentActivities(User $user, ?string $search = null, int $limit = 10): Collection
    {
        $activities = collect();
        $domainsByName = Domain::all()
            ->keyBy(fn ($d) => strtolower($d->name))
            ->sortByDesc(fn ($d, $k) => strlen($k));

        // 1. Automations that ran (AutomationLog includes hostname/type/status)
        $automationLogs = AutomationLog::with('automation.domain')
            ->latest('id')
            ->take(40)
            ->get();

        foreach ($automationLogs as $log) {
            $automation = $log->automation;
            $domain = $automation?->domain;
            if (!$automation || !$domain || !$user->canAccess($domain)) {
                continue;
            }

            $messageLower = strtolower((string) $log->message);
            $typeLabel = strtoupper((string) $automation->type);

            if (str_contains($messageLower, 'created') || str_contains($messageLower, 'settings updated')) {
                $title = "Automation ({$typeLabel}) configured for {$domain->name}";
            } elseif (str_contains($messageLower, 'cleanup')) {
                $title = "Automation cleanup for {$domain->name} ran against {$automation->hostname}";
            } elseif (str_contains($messageLower, 'dry-run') || str_contains($messageLower, 'test')) {
                $title = "Automation check for {$domain->name} ran against {$automation->hostname}";
            } else {
                $title = "Automation for {$domain->name} ran against {$automation->hostname}";
            }

            $status = $this->normalizeActivityStatus($log->status);
            $timestamp = Carbon::parse($log->created_at);

            $activities->push([
                'timestamp' => $timestamp,
                'date_formatted' => $timestamp->format('d M Y'),
                'time_formatted' => $timestamp->format('H:i'),
                'relative_time' => $timestamp->diffForHumans(),
                'category' => 'Automation',
                'category_bg' => '#eef2ff',
                'category_color' => '#4338ca',
                'title' => $title,
                'detail' => "{$typeLabel} · {$log->message}",
                'status_label' => $status['label'],
                'status_bg' => $status['bg'],
                'status_color' => $status['color'],
                'target_type' => 'domain',
                'target_id' => $domain->id,
            ]);
        }

        // 2. New fingerprint detections from CertHealthLog
        $healthLogs = CertHealthLog::with('domain')
            ->whereNull('error')
            ->whereNotNull('thumbprint_sha256')
            ->orderByDesc('id')
            ->take(250)
            ->get()
            ->reverse();

        $prevByEndpoint = [];
        $seenFingerprintChanges = [];

        foreach ($healthLogs as $hLog) {
            $domain = $hLog->domain;
            if (!$domain) {
                continue;
            }

            $endpointKey = "{$hLog->domain_id}_{$hLog->check_type}_{$hLog->ip_address}";
            $prevThumb = $prevByEndpoint[$endpointKey] ?? null;
            $prevByEndpoint[$endpointKey] = $hLog->thumbprint_sha256;

            if (!$prevThumb || $prevThumb === $hLog->thumbprint_sha256 || !$user->canAccess($domain)) {
                continue;
            }

            $timestamp = Carbon::parse($hLog->created_at);
            $dedupeKey = "{$hLog->domain_id}_{$hLog->thumbprint_sha256}_" . $timestamp->format('Y-m-d_H:i');

            if (isset($seenFingerprintChanges[$dedupeKey])) {
                continue;
            }
            $seenFingerprintChanges[$dedupeKey] = true;

            $oldShort = substr($prevThumb, 0, 8);
            $newShort = substr($hLog->thumbprint_sha256, 0, 8);

            $activities->push([
                'timestamp' => $timestamp,
                'date_formatted' => $timestamp->format('d M Y'),
                'time_formatted' => $timestamp->format('H:i'),
                'relative_time' => $timestamp->diffForHumans(),
                'category' => 'Fingerprint',
                'category_bg' => '#e0f2fe',
                'category_color' => '#0369a1',
                'title' => "New fingerprint for {$domain->name}",
                'detail' => "{$oldShort} → {$newShort} ({$hLog->check_type})",
                'status_label' => 'Updated',
                'status_bg' => '#dbeafe',
                'status_color' => '#1d4ed8',
                'target_type' => 'domain',
                'target_id' => $domain->id,
            ]);
        }

        // 3. Renewed certificates & generic status updates from AuditLog
        $relevantActions = [
            'acme_auto_renewal_success',
            'acme_auto_renewal_failed',
            'acme_manual_renewal_success',
            'acme_manual_renewal_failed',
            'acme_fulfill_success',
            'acme_error',
            'cert_fulfill_adcs',
            'cert_fulfill_manual',
            'cert_import',
            'pfx_import',
            'cert_archive_detail',
            'cert_archive',
            'cert_type_change',
            'domain_create',
            'domain_delete',
            'domain_toggle_status',
            'domain_toggle_dns',
            'domain_toggle_cert_health',
            'entra_secret_added',
            'entra_secret_remediated',
            'entra_secret_removed',
            'entra_app_added',
            'entra_app_removed',
            'security_permissions_fix',
            'settings_update',
            'auth_settings_update',
        ];

        $auditLogs = AuditLog::with('entraApp')
            ->whereIn('action', $relevantActions)
            ->latest('id')
            ->take(50)
            ->get();

        $canSeeAdminLogs = $user->canAccessDomainManagement() || $user->hasAccessTo('audit');
        $canSeeEntra = empty($user->guid) || $user->hasAccessTo('entra');

        foreach ($auditLogs as $aLog) {
            $mapped = $this->mapAuditLogToActivity($aLog, $user, $domainsByName, $canSeeAdminLogs, $canSeeEntra);
            if ($mapped) {
                $activities->push($mapped);
            }
        }

        if ($search) {
            $needle = strtolower($search);
            $activities = $activities->filter(function ($item) use ($needle) {
                return str_contains(strtolower($item['title']), $needle)
                    || str_contains(strtolower($item['detail'] ?? ''), $needle)
                    || str_contains(strtolower($item['category']), $needle)
                    || str_contains(strtolower($item['status_label']), $needle);
            });
        }

        return $activities
            ->sortByDesc('timestamp')
            ->take($limit)
            ->values();
    }

    protected function mapAuditLogToActivity(
        AuditLog $log,
        User $user,
        Collection $domainsByName,
        bool $canSeeAdminLogs,
        bool $canSeeEntra
    ): ?array {
        $action = $log->action;
        $description = (string) $log->description;

        // Access checks
        if (str_starts_with($action, 'entra_') || $log->entra_app_id) {
            if (!$canSeeEntra) {
                return null;
            }
        } elseif (in_array($action, ['settings_update', 'auth_settings_update', 'security_permissions_fix'], true)) {
            if (!$canSeeAdminLogs) {
                return null;
            }
        }

        // Try matching a domain mentioned in the description for linkability & access check
        $matchedDomain = null;
        foreach ($domainsByName as $domainKey => $domainModel) {
            if ($domainKey !== '' && str_contains(strtolower($description), $domainKey)) {
                $matchedDomain = $domainModel;
                break;
            }
        }

        if ($matchedDomain && !$user->canAccess($matchedDomain)) {
            return null;
        }

        $timestamp = Carbon::parse($log->created_at);
        $targetType = null;
        $targetId = null;

        if ($matchedDomain) {
            $targetType = 'domain';
            $targetId = $matchedDomain->id;
        } elseif ($log->entra_app_id) {
            $targetType = 'entra';
            $targetId = $log->entra_app_id;
        }

        $title = $description ?: ucfirst(str_replace('_', ' ', $action));
        $detail = null;
        $category = 'Status';
        $categoryBg = '#f1f5f9';
        $categoryColor = '#475569';
        $status = $this->normalizeActivityStatus('info');

        if (in_array($action, ['acme_auto_renewal_success', 'acme_manual_renewal_success', 'acme_fulfill_success'], true)) {
            $category = 'Renewal';
            $categoryBg = '#dcfce7';
            $categoryColor = '#15803d';
            $status = $this->normalizeActivityStatus('success');
            if ($matchedDomain) {
                $mode = $action === 'acme_auto_renewal_success' ? 'auto-renewed' : 'renewed';
                $title = "Certificate {$matchedDomain->name} {$mode}";
                $detail = $description;
            }
        } elseif (in_array($action, ['acme_auto_renewal_failed', 'acme_manual_renewal_failed', 'acme_error'], true)) {
            $category = 'Renewal';
            $categoryBg = '#fee2e2';
            $categoryColor = '#b91c1c';
            $status = $this->normalizeActivityStatus('failed');
            if ($matchedDomain) {
                $title = "Certificate {$matchedDomain->name} renewal failed";
                $detail = $description;
            }
        } elseif (in_array($action, ['cert_fulfill_adcs', 'cert_fulfill_manual', 'cert_import', 'pfx_import'], true)) {
            $category = 'Certificate';
            $categoryBg = '#e0f2fe';
            $categoryColor = '#0369a1';
            $status = $this->normalizeActivityStatus('success');
        } elseif (str_starts_with($action, 'entra_')) {
            $category = 'Entra ID';
            $categoryBg = '#ffedd5';
            $categoryColor = '#c2410c';
            if ($action === 'entra_secret_remediated') {
                $status = $this->normalizeActivityStatus('success');
            } elseif (str_contains($action, 'removed')) {
                $status = $this->normalizeActivityStatus('warning');
            }
        } elseif ($action === 'security_permissions_fix') {
            $status = $this->normalizeActivityStatus('success');
        }

        return [
            'timestamp' => $timestamp,
            'date_formatted' => $timestamp->format('d M Y'),
            'time_formatted' => $timestamp->format('H:i'),
            'relative_time' => $timestamp->diffForHumans(),
            'category' => $category,
            'category_bg' => $categoryBg,
            'category_color' => $categoryColor,
            'title' => $title,
            'detail' => $detail,
            'status_label' => $status['label'],
            'status_bg' => $status['bg'],
            'status_color' => $status['color'],
            'target_type' => $targetType,
            'target_id' => $targetId,
        ];
    }

    protected function normalizeActivityStatus(?string $status): array
    {
        $normalized = strtolower((string) $status);

        if (in_array($normalized, ['success', 'ok', 'completed'], true)) {
            return ['label' => 'Success', 'bg' => '#dcfce7', 'color' => '#15803d'];
        }
        if (in_array($normalized, ['failure', 'failed', 'error'], true)) {
            return ['label' => 'Failed', 'bg' => '#fee2e2', 'color' => '#b91c1c'];
        }
        if (in_array($normalized, ['warning', 'warn'], true)) {
            return ['label' => 'Warning', 'bg' => '#fef3c7', 'color' => '#b45309'];
        }

        return ['label' => 'Info', 'bg' => '#f1f5f9', 'color' => '#475569'];
    }

    protected function getAcmeRenewalAction(Certificate $cert, int $thresholdDays, bool $isLatestAcme = true): array
    {
        if (!$isLatestAcme) {
            return [
                'label' => 'ACME (superseded)',
                'short_label' => 'superseded',
                'status' => 'superseded',
                'badge_color' => '#64748b',
                'bg_color' => '#f1f5f9',
                'border_color' => '#e2e8f0',
                'tooltip' => 'A newer active ACME certificate exists for this domain.',
            ];
        }

        if (!$cert->domain || !$cert->domain->is_enabled) {
            return [
                'label' => 'ACME paused (domain disabled)',
                'short_label' => 'ACME paused',
                'status' => 'paused',
                'badge_color' => '#64748b',
                'bg_color' => '#f1f5f9',
                'border_color' => '#e2e8f0',
                'tooltip' => 'Domain is disabled; automatic ACME renewal will not run.',
            ];
        }

        $expiry = Carbon::parse($cert->expiry_date);
        if ($expiry->isPast()) {
            return [
                'label' => 'Expired (ACME overdue)',
                'short_label' => 'ACME overdue',
                'status' => 'expired',
                'badge_color' => '#dc2626',
                'bg_color' => '#fee2e2',
                'border_color' => '#fecaca',
                'tooltip' => 'Certificate expired on ' . $expiry->format('d M Y'),
            ];
        }

        $plannedRenewalDate = $expiry->copy()->subDays($thresholdDays);
        $daysToRenewal = (int) Carbon::now()->startOfDay()->diffInDays($plannedRenewalDate->copy()->startOfDay(), false);

        if ($daysToRenewal > 1) {
            return [
                'label' => "ACME in {$daysToRenewal} days",
                'short_label' => "in {$daysToRenewal}d",
                'days' => $daysToRenewal,
                'status' => 'scheduled',
                'badge_color' => '#0369a1',
                'bg_color' => '#e0f2fe',
                'border_color' => '#bae6fd',
                'tooltip' => 'Planned renewal: ' . $plannedRenewalDate->format('d M Y') . " ({$thresholdDays} days before expiry)",
            ];
        } elseif ($daysToRenewal === 1) {
            return [
                'label' => 'ACME tomorrow',
                'short_label' => 'tomorrow',
                'days' => 1,
                'status' => 'scheduled_soon',
                'badge_color' => '#0369a1',
                'bg_color' => '#e0f2fe',
                'border_color' => '#bae6fd',
                'tooltip' => 'Planned renewal: Tomorrow (' . $plannedRenewalDate->format('d M Y') . ')',
            ];
        } elseif ($daysToRenewal === 0) {
            return [
                'label' => 'ACME today',
                'short_label' => 'today',
                'days' => 0,
                'status' => 'due_today',
                'badge_color' => '#b45309',
                'bg_color' => '#fef3c7',
                'border_color' => '#fde68a',
                'tooltip' => 'Planned renewal is scheduled for today (' . $plannedRenewalDate->format('d M Y') . ')',
            ];
        } else {
            return [
                'label' => 'ACME renewal due',
                'short_label' => 'due now',
                'days' => $daysToRenewal,
                'status' => 'due',
                'badge_color' => '#d97706',
                'bg_color' => '#fffbeb',
                'border_color' => '#fde68a',
                'tooltip' => 'Renewal threshold reached on ' . $plannedRenewalDate->format('d M Y') . " ({$thresholdDays} days before expiry)",
            ];
        }
    }

    protected function getHealthColor(int $daysRemaining, int $yellow = 30, int $orange = 20, int $red = 10): string
    {
        if ($daysRemaining <= 0) {
            return '#e74c3c'; // Expired
        } elseif ($daysRemaining <= $red) {
            return '#c0392b'; // Critical
        } elseif ($daysRemaining <= $orange) {
            return '#e67e22'; // Urgent
        } elseif ($daysRemaining <= $yellow) {
            return '#f1c40f'; // Warning
        }
        return '#2ecc71'; // Healthy
    }
}
