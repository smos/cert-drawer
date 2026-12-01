@extends('layouts.app')

@section('content')
<div class="container-fluid">
    {{-- Header & Controls --}}
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; gap: 16px; flex-wrap: wrap;">
        <div>
            <h2 style="margin: 0; font-size: 1.5rem; font-weight: 700; color: var(--primary);">Expiration Overview</h2>
            <p style="margin: 2px 0 0 0; color: #64748b; font-size: 0.85rem;">
                Upcoming certificate and secret expirations with planned ACME renewal actions.
            </p>
        </div>

        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            {{-- Search Form --}}
            <form action="{{ route('dashboard') }}" method="GET" style="display: flex; gap: 6px; margin: 0;">
                <input type="text" name="search" value="{{ $search }}" placeholder="Search name, tags, serial..."
                       style="padding: 7px 11px; border: 1px solid #cbd5e1; border-radius: 6px; width: 220px; font-size: 0.85rem; outline: none;">
                <input type="hidden" name="days" value="{{ $days }}">
                <input type="hidden" name="type" value="{{ $typeFilter }}">
                <input type="hidden" name="view" value="{{ $view }}">
                <button type="submit" class="btn btn-primary" style="padding: 7px 13px; font-size: 0.85rem;">Search</button>
                @if($search)
                    <a href="{{ route('dashboard', ['days' => $days, 'type' => $typeFilter, 'view' => $view]) }}"
                       class="btn" style="text-decoration: none; background: #94a3b8; color: white; padding: 7px 11px; font-size: 0.85rem; display: flex; align-items: center;">Clear</a>
                @endif
            </form>

            {{-- View Toggle (List vs Calendar) --}}
            <div style="display: flex; background: #e2e8f0; padding: 3px; border-radius: 6px; gap: 2px;">
                <a href="{{ route('dashboard', array_merge(request()->all(), ['view' => 'list'])) }}"
                   style="text-decoration: none; padding: 5px 11px; font-size: 0.8rem; font-weight: 600; border-radius: 4px; display: flex; align-items: center; gap: 5px; {{ $view !== 'calendar' ? 'background: white; color: var(--primary); box-shadow: 0 1px 2px rgba(0,0,0,0.08);' : 'color: #64748b;' }}">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                    List
                </a>
                <a href="{{ route('dashboard', array_merge(request()->all(), ['view' => 'calendar'])) }}"
                   style="text-decoration: none; padding: 5px 11px; font-size: 0.8rem; font-weight: 600; border-radius: 4px; display: flex; align-items: center; gap: 5px; {{ $view === 'calendar' ? 'background: white; color: var(--primary); box-shadow: 0 1px 2px rgba(0,0,0,0.08);' : 'color: #64748b;' }}">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                    Calendar
                </a>
            </div>
        </div>
    </div>

    {{-- Filter Toolbar: Timeframe & Type --}}
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; gap: 12px; flex-wrap: wrap; background: white; padding: 10px 14px; border-radius: 8px; border: 1px solid #e2e8f0; box-shadow: 0 1px 2px rgba(0,0,0,0.03);">
        @if($view === 'calendar')
            <div style="display: flex; align-items: center; gap: 8px; font-size: 0.82rem; color: #64748b;">
                <span style="font-weight: 600; color: #475569;">Range:</span>
                <span>4-week calendar grid</span>
            </div>
        @else
            {{-- Timeframe Pills --}}
            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                <span style="font-size: 0.82rem; font-weight: 600; color: #475569; margin-right: 4px;">Timeframe:</span>
                @foreach(['30' => '30 Days', '60' => '60 Days', '90' => '90 Days', '180' => '180 Days', 'all' => 'All Upcoming'] as $k => $label)
                    <a href="{{ route('dashboard', array_merge(request()->all(), ['days' => $k])) }}"
                       style="text-decoration: none; padding: 4px 10px; border-radius: 20px; font-size: 0.78rem; font-weight: 600; transition: all 0.15s; {{ $days === (string)$k ? 'background: var(--primary); color: white;' : 'background: #f1f5f9; color: #475569;' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
        @endif

        {{-- Type Pills --}}
        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
            <span style="font-size: 0.82rem; font-weight: 600; color: #475569; margin-right: 4px;">Type:</span>
            <a href="{{ route('dashboard', array_merge(request()->all(), ['type' => 'all'])) }}"
               style="text-decoration: none; padding: 4px 10px; border-radius: 20px; font-size: 0.78rem; font-weight: 600; {{ $typeFilter === 'all' ? 'background: var(--accent); color: white;' : 'background: #f1f5f9; color: #475569;' }}">
                All ({{ $stats['total'] }})
            </a>
            <a href="{{ route('dashboard', array_merge(request()->all(), ['type' => 'cert'])) }}"
               style="text-decoration: none; padding: 4px 10px; border-radius: 20px; font-size: 0.78rem; font-weight: 600; {{ $typeFilter === 'cert' ? 'background: var(--accent); color: white;' : 'background: #f1f5f9; color: #475569;' }}">
                TLS Certs ({{ $stats['certificates'] }})
            </a>
            @if($stats['acme'] > 0)
                <a href="{{ route('dashboard', array_merge(request()->all(), ['type' => 'acme'])) }}"
                   style="text-decoration: none; padding: 4px 10px; border-radius: 20px; font-size: 0.78rem; font-weight: 600; {{ $typeFilter === 'acme' ? 'background: #0284c7; color: white;' : 'background: #e0f2fe; color: #0369a1;' }}">
                    ACME ({{ $stats['acme'] }})
                </a>
            @endif
            @if($stats['entra'] > 0)
                <a href="{{ route('dashboard', array_merge(request()->all(), ['type' => 'entra'])) }}"
                   style="text-decoration: none; padding: 4px 10px; border-radius: 20px; font-size: 0.78rem; font-weight: 600; {{ $typeFilter === 'entra' ? 'background: #ea580c; color: white;' : 'background: #ffedd5; color: #c2410c;' }}">
                    Entra ID ({{ $stats['entra'] }})
                </a>
            @endif
        </div>
    </div>

    @if($view === 'calendar')
        {{-- Legacy 4-week Calendar Grid View --}}
        <div style="display: flex; gap: 20px; font-size: 0.85rem; margin-bottom: 12px; justify-content: flex-end;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <div style="width: 14px; height: 14px; background: #fff; border: 1px solid #ddd; border-radius: 3px;"></div>
                <span>Weekday</span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <div style="width: 14px; height: 14px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 3px;"></div>
                <span>Weekend</span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <div style="width: 14px; height: 14px; border: 2px solid var(--accent); border-radius: 3px;"></div>
                <span>Today</span>
            </div>
        </div>

        <div class="calendar-grid">
            <div class="calendar-header">
                <div>Monday</div>
                <div>Tuesday</div>
                <div>Wednesday</div>
                <div>Thursday</div>
                <div>Friday</div>
                <div>Saturday</div>
                <div>Sunday</div>
            </div>

            @foreach($calendar as $week)
                <div class="calendar-row">
                    @foreach($week as $day)
                        <div class="calendar-day {{ $day['is_weekend'] ? 'weekend' : '' }} {{ $day['is_today'] ? 'today' : '' }}">
                            <div class="day-number">{{ $day['date']->format('j') }} <span class="day-month">{{ $day['date']->format('M') }}</span></div>
                            <div class="day-events">
                                @foreach($day['events'] as $event)
                                    <div class="event-item"
                                         onclick="{{ $event['type'] === 'certificate' ? 'openDrawer('.$event['id'].')' : 'openEntraDrawer('.$event['id'].')' }}"
                                         title="{{ $event['name'] }} ({{ $event['expiry_time'] }})"
                                         style="background: {{ $event['color'] }}; border-left-color: {{ $event['border'] }};">
                                        <span class="event-time">{{ $event['expiry_time'] }}</span>
                                        <span class="event-name">{{ $event['name'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @else
        {{-- Dense List View --}}
        <div class="table-responsive" style="background: white; border-radius: 8px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); overflow: hidden;">
            @if($items->isEmpty())
                <div style="padding: 36px 20px; text-align: center; color: #64748b;">
                    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom: 10px;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                    <div style="font-size: 1.05rem; font-weight: 600; color: #334155;">No expiring items found</div>
                    <p style="font-size: 0.88rem; margin-top: 6px;">
                        @if($search)
                            No certificates or secrets matching "{{ $search }}" within the selected timeframe.
                            <div style="margin-top: 10px;">
                                <a href="{{ route('dashboard', ['days' => $days, 'type' => $typeFilter, 'view' => $view]) }}" class="btn btn-sm" style="background: #e2e8f0; color: #334155; text-decoration: none;">Clear Search</a>
                            </div>
                        @else
                            No certificates or secrets are scheduled to expire in the selected timeframe.
                            @if($days !== 'all')
                                <div style="margin-top: 10px;">
                                    <a href="{{ route('dashboard', ['days' => 'all', 'type' => $typeFilter, 'view' => $view]) }}" class="btn btn-sm" style="background: var(--accent); color: white; text-decoration: none;">View All Upcoming</a>
                                </div>
                            @endif
                        @endif
                    </p>
                </div>
            @else
                <table class="dense-table" style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0; color: #475569; font-weight: 600; text-align: left;">
                            <th style="padding: 8px 12px; white-space: nowrap; width: 115px;">Date</th>
                            <th style="padding: 8px 12px; white-space: nowrap; width: 120px;">Weekday</th>
                            <th style="padding: 8px 12px; min-width: 240px;">Certificate / Target Name</th>
                            <th style="padding: 8px 12px; white-space: nowrap; width: 90px;">Type</th>
                            <th style="padding: 8px 12px; white-space: nowrap; width: 185px;">Planned Renewal / Action</th>
                            <th style="padding: 8px 12px; white-space: nowrap; width: 125px;">Expires In</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $item)
                            <tr class="dense-row {{ $item['is_today'] ? 'is-today' : '' }} {{ $item['is_past'] ? 'is-past' : '' }}"
                                onclick="{{ $item['type'] === 'certificate' ? 'openDrawer('.$item['id'].')' : 'openEntraDrawer('.$item['id'].')' }}"
                                style="border-bottom: 1px solid #f1f5f9; cursor: pointer; transition: background 0.12s; {{ $item['is_today'] ? 'background: #f0fdf4; border-left: 3px solid #16a34a;' : '' }}">

                                {{-- Date --}}
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap;" title="{{ $item['date_str'] }} {{ $item['expiry_time'] }}">
                                    <span style="font-weight: 600; color: #1e293b;">{{ $item['date_formatted'] }}</span>
                                </td>

                                {{-- Weekday --}}
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap;">
                                    <span style="font-weight: 500; color: {{ $item['is_weekend'] ? '#94a3b8' : '#334155' }};">
                                        {{ $item['weekday'] }}
                                    </span>
                                    @if($item['is_today'])
                                        <span style="font-size: 0.65rem; background: #dcfce7; color: #15803d; padding: 1px 6px; border-radius: 10px; font-weight: 700; margin-left: 4px;">Today</span>
                                    @endif
                                </td>

                                {{-- Certificate / Target Name --}}
                                <td style="padding: 7px 12px; vertical-align: middle;">
                                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                        <strong class="domain-title" style="color: var(--primary); font-size: 0.9rem; word-break: break-word;">
                                            {{ $item['name'] }}
                                        </strong>
                                        @if(!empty($item['detail']))
                                            <span style="color: #64748b; font-size: 0.8rem;">({{ $item['detail'] }})</span>
                                        @endif
                                        @if(!$item['domain_enabled'])
                                            <span style="font-size: 0.65rem; background: #fee2e2; color: #b91c1c; padding: 1px 6px; border-radius: 4px; font-weight: 600;">Disabled</span>
                                        @endif
                                        @if(!empty($item['tags']) && count($item['tags']) > 0)
                                            @foreach($item['tags'] as $tag)
                                                <span class="tag {{ $tag->type }}" style="font-size: 0.65rem; padding: 1px 6px; margin: 0;">{{ $tag->name }}</span>
                                            @endforeach
                                        @endif
                                        @if(!empty($item['issuer']) && $item['type'] === 'certificate')
                                            <span style="font-size: 0.72rem; color: #94a3b8;" title="Issuer: {{ $item['issuer'] }}">
                                                · {{ Str::limit(str_replace('CN=', '', explode(',', $item['issuer'])[0]), 26) }}
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                {{-- Type --}}
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap;">
                                    @if($item['type'] === 'certificate')
                                        <span class="tag" style="background: #e2e8f0; color: #334155; margin: 0; font-size: 0.72rem; padding: 2px 7px;">TLS Cert</span>
                                    @else
                                        <span class="tag" style="background: #ffedd5; color: #9a3412; margin: 0; font-size: 0.72rem; padding: 2px 7px;">Entra ID</span>
                                    @endif
                                </td>

                                {{-- Planned Renewal / Action --}}
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap;">
                                    @if($item['is_acme'] && !empty($item['acme_action']))
                                        <span class="badge-acme-action"
                                              style="display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 12px; font-size: 0.78rem; font-weight: 600; background: {{ $item['acme_action']['bg_color'] }}; color: {{ $item['acme_action']['badge_color'] }}; border: 1px solid {{ $item['acme_action']['border_color'] }};"
                                              title="{{ $item['acme_action']['tooltip'] }}">
                                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
                                            <span>{{ $item['acme_action']['label'] }}</span>
                                        </span>
                                    @elseif($item['type'] === 'certificate')
                                        @if($item['sub_type'] === 'adcs')
                                            <span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 10px; font-size: 0.73rem; background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe;">ADCS</span>
                                        @else
                                            <span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 10px; font-size: 0.73rem; background: #f1f5f9; color: #64748b; border: 1px solid #e2e8f0;">Manual</span>
                                        @endif
                                    @else
                                        <span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 10px; font-size: 0.73rem; background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5;">Entra ID</span>
                                    @endif
                                </td>

                                {{-- Expires In --}}
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap;" title="Expires {{ $item['date_str'] }} at {{ $item['expiry_time'] }}">
                                    <div style="display: inline-flex; align-items: center; gap: 6px;">
                                        <span style="width: 7px; height: 7px; border-radius: 50%; background: {{ $item['health_color'] }}; flex-shrink: 0;"></span>
                                        <span style="font-weight: 600; font-size: 0.82rem; color: {{ $item['health_color'] }};">
                                            @if($item['is_past'])
                                                Expired
                                            @elseif($item['is_today'])
                                                Today ({{ $item['expiry_time'] }})
                                            @elseif($item['days_until_expiry'] === 1)
                                                Tomorrow
                                            @else
                                                in {{ $item['days_until_expiry'] }} days
                                            @endif
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    {{-- Recent Activity & Status Updates --}}
    <div style="margin-top: 28px;">
        <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px; gap: 12px; flex-wrap: wrap;">
            <div>
                <h3 style="margin: 0; font-size: 1.15rem; font-weight: 700; color: var(--primary);">Recent Activity & Status Updates</h3>
                <p style="margin: 2px 0 0 0; color: #64748b; font-size: 0.82rem;">
                    Latest certificate renewals, fingerprint changes, automations, and system status updates.
                </p>
            </div>
            @if(Auth::user()->hasAccessTo('audit'))
                <a href="{{ route('audit.index') }}" style="font-size: 0.82rem; font-weight: 600; color: var(--accent); text-decoration: none;">
                    View All Audit Logs &rarr;
                </a>
            @endif
        </div>

        <div class="table-responsive" style="background: white; border-radius: 8px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.04); overflow: hidden;">
            @if($recentActivities->isEmpty())
                <div style="padding: 24px 20px; text-align: center; color: #64748b; font-size: 0.88rem;">
                    No recent activity recorded yet.
                </div>
            @else
                <table class="dense-table recent-activity-table" style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0; color: #475569; font-weight: 600; text-align: left;">
                            <th style="padding: 8px 12px; white-space: nowrap; width: 155px;">Date & Time</th>
                            <th style="padding: 8px 12px; white-space: nowrap; width: 105px;">Category</th>
                            <th style="padding: 8px 12px;">Update</th>
                            <th style="padding: 8px 12px; white-space: nowrap; width: 105px; text-align: right;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentActivities as $activity)
                            @php
                                $rowClick = '';
                                if ($activity['target_type'] === 'domain' && $activity['target_id']) {
                                    $rowClick = 'openDrawer(' . (int) $activity['target_id'] . ')';
                                } elseif ($activity['target_type'] === 'entra' && $activity['target_id']) {
                                    $rowClick = 'openEntraDrawer(' . (int) $activity['target_id'] . ')';
                                }
                            @endphp
                            <tr class="{{ $rowClick ? 'dense-row' : '' }}"
                                @if($rowClick) onclick="{{ $rowClick }}" @endif
                                style="border-bottom: 1px solid #f1f5f9; {{ $rowClick ? 'cursor: pointer;' : '' }} transition: background 0.12s;">
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap;" title="{{ $activity['relative_time'] }}">
                                    <span style="font-weight: 600; color: #1e293b;">{{ $activity['date_formatted'] }}</span>
                                    <span style="color: #64748b; font-size: 0.8rem; margin-left: 4px;">{{ $activity['time_formatted'] }}</span>
                                </td>
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap;">
                                    <span style="display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 0.72rem; font-weight: 600; background: {{ $activity['category_bg'] }}; color: {{ $activity['category_color'] }};">
                                        {{ $activity['category'] }}
                                    </span>
                                </td>
                                <td style="padding: 7px 12px; vertical-align: middle;">
                                    <span class="domain-title" style="font-weight: 600; color: var(--primary);">{{ $activity['title'] }}</span>
                                    @if(!empty($activity['detail']))
                                        <span style="color: #64748b; font-size: 0.78rem; margin-left: 6px;" title="{{ $activity['detail'] }}">· {{ Str::limit($activity['detail'], 110) }}</span>
                                    @endif
                                </td>
                                <td style="padding: 7px 12px; vertical-align: middle; white-space: nowrap; text-align: right;">
                                    <span style="display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 0.72rem; font-weight: 600; background: {{ $activity['status_bg'] }}; color: {{ $activity['status_color'] }};">
                                        {{ $activity['status_label'] }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</div>

<style>
    .dense-row:hover {
        background: #f8fafc !important;
    }
    .dense-row:hover .domain-title {
        color: var(--accent) !important;
    }

    /* Calendar Grid Styles */
    .calendar-grid {
        display: flex;
        flex-direction: column;
        background: var(--white);
        border: 1px solid var(--border);
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 4px 6px rgba(0,0,0,0.05);
    }

    .calendar-header {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        background: var(--primary);
        color: white;
        font-weight: 600;
        text-align: center;
    }

    .calendar-header div {
        padding: 10px;
        border-right: 1px solid var(--secondary);
    }

    .calendar-header div:last-child {
        border-right: none;
    }

    .calendar-row {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        border-bottom: 1px solid var(--border);
        min-height: 150px;
    }

    .calendar-row:last-child {
        border-bottom: none;
    }

    .calendar-day {
        padding: 10px;
        border-right: 1px solid var(--border);
        display: flex;
        flex-direction: column;
        background: #fff;
        transition: background 0.2s;
    }

    .calendar-day:last-child {
        border-right: none;
    }

    .calendar-day.weekend {
        background: #f9f9f9;
    }

    .calendar-day.today {
        border: 2px solid var(--accent);
        z-index: 1;
    }

    .day-number {
        font-weight: 700;
        font-size: 1.1rem;
        margin-bottom: 10px;
        color: var(--secondary);
    }

    .day-number .day-month {
        font-size: 0.75rem;
        font-weight: 400;
        color: #888;
        text-transform: uppercase;
    }

    .day-events {
        display: flex;
        flex-direction: column;
        gap: 4px;
        flex: 1;
        overflow-y: auto;
    }

    .event-item {
        background: #e1f5fe;
        border-left: 3px solid var(--accent);
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 0.8rem;
        cursor: pointer;
        display: flex;
        gap: 5px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: transform 0.1s, background 0.1s;
    }

    .event-item:hover {
        transform: scale(1.02);
        background: #b3e5fc;
    }

    .event-time {
        font-weight: 700;
        color: var(--primary);
        font-size: 0.75rem;
    }

    .event-name {
        color: var(--secondary);
        overflow: hidden;
        text-overflow: ellipsis;
    }
</style>
@endsection
