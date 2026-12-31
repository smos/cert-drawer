@extends('layouts.app')

@section('content')
@if(session('success'))
    <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #c3e6cb;">
        {{ session('success') }}
    </div>
@endif

@if($errors->any())
    <div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #f5c6cb;">
        <ul style="margin: 0; padding-left: 20px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; gap: 15px; flex-wrap: wrap;">
    <div>
        <h2 style="margin: 0;">API Tokens</h2>
        <p style="margin: 4px 0 0 0; font-size: 0.9rem; color: #666;">
            Manage host-scoped bearer tokens for pulling certificates and PFX bundles via <code>/api/v1/certs/{domain}</code>.
        </p>
    </div>
    <div style="display: flex; gap: 10px; align-items: center;">
        <div style="background: white; padding: 10px 15px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); font-size: 0.85rem; display: flex; gap: 18px;">
            <div>
                <span style="color: #666;">Total:</span>
                <strong>{{ $tokens->count() }}</strong>
            </div>
            <div>
                <span style="color: #666;">Active:</span>
                <strong style="color: #27ae60;">{{ $tokens->filter(fn($t) => $t->status_label === 'active')->count() }}</strong>
            </div>
            <div>
                <span style="color: #666;">Stale (&gt;7d):</span>
                <strong style="color: #e67e22;">{{ $tokens->filter(fn($t) => $t->status_label === 'stale')->count() }}</strong>
            </div>
            <div>
                <span style="color: #666;">Revoked / Expired:</span>
                <strong style="color: #c0392b;">{{ $tokens->filter(fn($t) => in_array($t->status_label, ['revoked', 'expired'], true))->count() }}</strong>
            </div>
        </div>
        <a href="{{ route('api-tokens.download-script') }}" class="btn" style="background: #ecf0f1; color: #2c3e50; text-decoration: none;">Download Script (.ps1)</a>
        <button class="btn btn-primary" onclick="openCreateTokenModal()">+ Create Token</button>
    </div>
</div>

<div style="background: #eef6fc; border: 1px solid #cce0f5; border-left: 4px solid #3498db; padding: 12px 15px; border-radius: 6px; margin-bottom: 20px; font-size: 0.85rem; color: #2c3e50;">
    <strong>Scoping &amp; URL Note:</strong> Tokens match exact domain records only (even for wildcard records like <code>*.example.com</code>).
    When calling the API for a wildcard domain, replace <code>*.</code> with <code>wildcard.</code> in the URL path
    (e.g. <code>/api/v1/certs/wildcard.example.com/metadata</code>).
</div>

<div class="table-responsive" style="background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); overflow: hidden;">
    <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem;">
        <thead>
            <tr style="background: #f8f9fa; border-bottom: 2px solid #eee; text-align: left;">
                <th style="padding: 12px 15px;">Host / Name</th>
                <th style="padding: 12px 15px;">Prefix</th>
                <th style="padding: 12px 15px;">Allowed Domain(s)</th>
                <th style="padding: 12px 15px;">Status</th>
                <th style="padding: 12px 15px;">Last Check-in</th>
                <th style="padding: 12px 15px;">Last IP / Action</th>
                <th style="padding: 12px 15px;">Expires</th>
                <th style="padding: 12px 15px; text-align: right;">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($tokens as $token)
                @php
                    $statusStyles = [
                        'active' => ['bg' => '#d4edda', 'color' => '#155724', 'label' => 'Active'],
                        'stale' => ['bg' => '#fff3cd', 'color' => '#856404', 'label' => 'Stale (>7d)'],
                        'never_used' => ['bg' => '#e2e3e5', 'color' => '#383d41', 'label' => 'Never Used'],
                        'expired' => ['bg' => '#f8d7da', 'color' => '#721c24', 'label' => 'Expired'],
                        'revoked' => ['bg' => '#f8d7da', 'color' => '#721c24', 'label' => 'Revoked'],
                    ];
                    $st = $statusStyles[$token->status_label] ?? $statusStyles['never_used'];
                @endphp
                <tr style="border-bottom: 1px solid #eee; {{ !$token->is_active ? 'opacity: 0.7;' : '' }}">
                    <td style="padding: 12px 15px;">
                        <strong>{{ $token->name }}</strong>
                        @if($token->creator)
                            <div style="font-size: 0.75rem; color: #888;">Created by {{ $token->creator->name }}</div>
                        @endif
                    </td>
                    <td style="padding: 12px 15px; font-family: monospace; font-size: 0.85rem;">
                        {{ $token->token_prefix }}…
                    </td>
                    <td style="padding: 12px 15px;">
                        <div style="display: flex; flex-wrap: wrap; gap: 4px;">
                            @foreach($token->allowed_domains ?? [] as $d)
                                <span class="tag" style="margin-left: 0; background: #e9f2fb; color: #1b4f72; font-family: monospace;">{{ $d }}</span>
                            @endforeach
                        </div>
                    </td>
                    <td style="padding: 12px 15px;">
                        <span class="tag" style="margin-left: 0; background: {{ $st['bg'] }}; color: {{ $st['color'] }}; font-weight: 600;">
                            {{ $st['label'] }}
                        </span>
                    </td>
                    <td style="padding: 12px 15px; font-size: 0.85rem;">
                        @if($token->last_used_at)
                            <span title="{{ $token->last_used_at->toDateTimeString() }}">{{ $token->last_used_at->diffForHumans() }}</span>
                        @else
                            <span style="color: #999;">Never</span>
                        @endif
                    </td>
                    <td style="padding: 12px 15px; font-size: 0.8rem; font-family: monospace; color: #555;">
                        @if($token->last_used_ip || $token->last_action)
                            <div>{{ $token->last_used_ip ?? '-' }}</div>
                            @if($token->last_action)
                                <div style="color: #888;">{{ $token->last_action }}</div>
                            @endif
                        @else
                            <span style="color: #999;">-</span>
                        @endif
                    </td>
                    <td style="padding: 12px 15px; font-size: 0.85rem;">
                        @if($token->expires_at)
                            <span title="{{ $token->expires_at->toDateTimeString() }}" style="{{ $token->isExpired() ? 'color:#c0392b; font-weight:600;' : '' }}">
                                {{ $token->expires_at->format('Y-m-d') }}
                            </span>
                        @else
                            <span style="color: #888;">Never</span>
                        @endif
                    </td>
                    @php
                        $editPayload = [
                            'id' => $token->id,
                            'name' => $token->name,
                            'allowed_domains' => $token->allowed_domains ?? [],
                            'expires_at' => $token->expires_at ? $token->expires_at->format('Y-m-d') : '',
                        ];
                    @endphp
                    <td style="padding: 12px 15px; text-align: right; white-space: nowrap;">
                        <div style="display: inline-flex; gap: 5px;">
                            <button type="button" class="btn btn-sm" style="background: #ecf0f1; color: #2c3e50;"
                                onclick='openEditTokenModal(@json($editPayload))'>Edit</button>
                            <form action="{{ route('api-tokens.rotate', $token) }}" method="POST" onsubmit="return confirm('Rotate token for {{ addslashes($token->name) }}? The old token will stop working immediately.');">
                                @csrf
                                <button type="submit" class="btn btn-sm" style="background: #f39c12; color: white;">Rotate</button>
                            </form>
                            <form action="{{ route('api-tokens.toggle', $token) }}" method="POST" onsubmit="return confirm('{{ $token->is_active ? 'Revoke' : 'Re-enable' }} token for {{ addslashes($token->name) }}?');">
                                @csrf
                                <button type="submit" class="btn btn-sm" style="background: {{ $token->is_active ? '#7f8c8d' : '#27ae60' }}; color: white;">
                                    {{ $token->is_active ? 'Revoke' : 'Enable' }}
                                </button>
                            </form>
                            <form action="{{ route('api-tokens.destroy', $token) }}" method="POST" onsubmit="return confirm('Permanently delete token for {{ addslashes($token->name) }}? This cannot be undone.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm" style="background: #c0392b; color: white;">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="padding: 30px; text-align: center; color: #888;">
                        No API tokens configured yet. Click <strong>+ Create Token</strong> to provision a host.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<!-- Create / Edit Token Modal -->
<div id="token-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:25px 30px; box-shadow:0 0 25px rgba(0,0,0,0.35); z-index:1200; border-radius:8px; width:520px; max-width:95vw; max-height:90vh; overflow-y:auto;">
    <h3 id="token-modal-title" style="margin-top: 0;">Create API Token</h3>
    <form id="token-modal-form" method="POST" action="{{ route('api-tokens.store') }}">
        @csrf
        <input type="hidden" name="_method" id="token-modal-method" value="POST">

        <div style="margin-bottom: 15px;">
            <label for="token-name" style="font-weight: 600; display: block; margin-bottom: 5px;">Host / Client Name</label>
            <input type="text" id="token-name" name="name" required placeholder="e.g. win-iis-01" style="width: 100%; padding: 8px 10px; border: 1px solid #ddd; border-radius: 4px;">
        </div>

        <div style="margin-bottom: 15px;">
            <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 5px;">
                <label for="token-domain-search" style="font-weight: 600;">Allowed Domain(s) <small style="font-weight: normal; color: #666;">(exact match only)</small></label>
                <span id="token-domain-count" style="font-size: 0.78rem; color: #666;">0 selected</span>
            </div>
            <div id="token-selected-domains" style="display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 8px;"></div>
            <div style="display: flex; gap: 6px; margin-bottom: 6px;">
                <input type="text" id="token-domain-search" placeholder="Search domains..." autocomplete="off" style="flex: 1; padding: 7px 10px; border: 1px solid #ddd; border-radius: 4px; font-size: 0.9rem;">
                <button type="button" class="btn btn-sm" id="token-domain-clear-search" style="background: #ecf0f1; color: #2c3e50; display: none;" onclick="clearDomainSearch()">Clear</button>
            </div>
            <div id="token-domains-list" style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; border-radius: 4px; padding: 8px 10px; background: #fafafa;">
                @forelse($domains as $domain)
                    <label class="token-domain-item" data-domain="{{ strtolower($domain->name) }}" style="display: flex; align-items: center; gap: 8px; padding: 4px 0; cursor: pointer; font-size: 0.9rem;">
                        <input type="checkbox" name="allowed_domains[]" value="{{ strtolower($domain->name) }}" class="token-domain-checkbox">
                        <span style="font-family: monospace;">{{ $domain->name }}</span>
                        @if(!$domain->is_enabled)
                            <span style="font-size: 0.75rem; color: #c0392b;">(disabled)</span>
                        @endif
                    </label>
                @empty
                    <p style="margin: 0; font-size: 0.85rem; color: #888;">No domains available.</p>
                @endforelse
                <p id="token-domains-no-match" style="display: none; margin: 4px 0; font-size: 0.85rem; color: #888;">No domains match your search.</p>
            </div>
        </div>

        <div style="margin-bottom: 20px;">
            <label for="token-expires-at" style="font-weight: 600; display: block; margin-bottom: 5px;">Expiration Date <small style="font-weight: normal; color: #666;">(optional)</small></label>
            <input type="date" id="token-expires-at" name="expires_at" style="width: 100%; padding: 8px 10px; border: 1px solid #ddd; border-radius: 4px;">
        </div>

        <div style="text-align: right; display: flex; justify-content: flex-end; gap: 8px;">
            <button type="button" class="btn" onclick="closeTokenModal()">Cancel</button>
            <button type="submit" class="btn btn-primary" id="token-modal-submit">Create Token</button>
        </div>
    </form>
</div>

<!-- One-time Secret Reveal Modal -->
@if(session('revealed_token'))
    @php
        $revealed = session('revealed_token');
        $sampleDomain = $revealed['domains'][0] ?? 'app.example.com';
        $urlDomain = str_starts_with($sampleDomain, '*.') ? 'wildcard.' . substr($sampleDomain, 2) : $sampleDomain;
    @endphp
    <div id="reveal-token-modal" style="position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:25px 30px; box-shadow:0 0 30px rgba(0,0,0,0.45); z-index:1300; border-radius:8px; width:600px; max-width:95vw;">
        <h3 style="margin-top: 0; color: #2c3e50;">API Token {{ ucfirst($revealed['action']) }}: {{ $revealed['name'] }}</h3>
        <div style="background: #fff3cd; color: #856404; border: 1px solid #ffeeba; padding: 10px 12px; border-radius: 4px; font-size: 0.85rem; margin-bottom: 15px;">
            <strong>Copy this token now.</strong> For security, only its SHA-256 hash is stored and it cannot be viewed again.
        </div>
        <div style="display: flex; gap: 8px; margin-bottom: 15px;">
            <input type="text" id="revealed-token-value" readonly value="{{ $revealed['token'] }}" style="flex: 1; padding: 10px; font-family: monospace; font-size: 0.85rem; border: 1px solid #ccc; border-radius: 4px; background: #f8f9fa;">
            <button type="button" class="btn btn-primary" onclick="copyRevealedToken()">Copy</button>
        </div>
        <div style="font-size: 0.8rem; color: #555; margin-bottom: 18px;">
            Endpoint example: <code>{{ url("/api/v1/certs/{$urlDomain}/metadata") }}</code>
        </div>
        <div style="text-align: right;">
            <button type="button" class="btn" onclick="document.getElementById('reveal-token-modal').style.display='none'; document.getElementById('overlay').classList.remove('active');">I Have Saved It</button>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.getElementById('overlay').classList.add('active');
        });
        function copyRevealedToken() {
            const input = document.getElementById('revealed-token-value');
            input.select();
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value);
            } else {
                document.execCommand('copy');
            }
        }
    </script>
@endif

<script>
    function filterTokenDomains() {
        const input = document.getElementById('token-domain-search');
        const clearBtn = document.getElementById('token-domain-clear-search');
        const noMatch = document.getElementById('token-domains-no-match');
        const query = (input.value || '').trim().toLowerCase();

        clearBtn.style.display = query ? 'inline-block' : 'none';

        let visibleCount = 0;
        document.querySelectorAll('.token-domain-item').forEach(item => {
            const domain = item.getAttribute('data-domain') || '';
            const matches = !query || domain.includes(query);
            item.style.display = matches ? 'flex' : 'none';
            if (matches) visibleCount++;
        });

        const totalItems = document.querySelectorAll('.token-domain-item').length;
        noMatch.style.display = (totalItems > 0 && visibleCount === 0) ? 'block' : 'none';
    }

    function clearDomainSearch() {
        const input = document.getElementById('token-domain-search');
        input.value = '';
        filterTokenDomains();
        input.focus();
    }

    function renderSelectedDomains() {
        const container = document.getElementById('token-selected-domains');
        const countEl = document.getElementById('token-domain-count');
        const checked = Array.from(document.querySelectorAll('.token-domain-checkbox:checked'));

        countEl.textContent = `${checked.length} selected`;
        container.innerHTML = '';

        checked.forEach(cb => {
            const chip = document.createElement('span');
            chip.className = 'tag';
            chip.style.cssText = 'margin-left: 0; background: #e9f2fb; color: #1b4f72; font-family: monospace; display: inline-flex; align-items: center; gap: 5px; padding: 3px 8px;';

            const label = document.createElement('span');
            label.textContent = cb.value;

            const removeBtn = document.createElement('span');
            removeBtn.textContent = '×';
            removeBtn.title = 'Remove selection';
            removeBtn.style.cssText = 'cursor: pointer; font-weight: bold;';
            removeBtn.onclick = () => {
                cb.checked = false;
                renderSelectedDomains();
            };

            chip.appendChild(label);
            chip.appendChild(removeBtn);
            container.appendChild(chip);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const searchInput = document.getElementById('token-domain-search');
        if (searchInput) {
            searchInput.addEventListener('input', filterTokenDomains);
        }
        document.querySelectorAll('.token-domain-checkbox').forEach(cb => {
            cb.addEventListener('change', renderSelectedDomains);
        });
    });

    function openCreateTokenModal() {
        document.getElementById('token-modal-title').innerText = 'Create API Token';
        document.getElementById('token-modal-form').action = '{{ route('api-tokens.store') }}';
        document.getElementById('token-modal-method').value = 'POST';
        document.getElementById('token-modal-submit').innerText = 'Create Token';
        document.getElementById('token-name').value = '';
        document.getElementById('token-expires-at').value = '';
        document.getElementById('token-domain-search').value = '';
        document.querySelectorAll('.token-domain-checkbox').forEach(cb => cb.checked = false);
        filterTokenDomains();
        renderSelectedDomains();
        document.getElementById('token-modal').style.display = 'block';
        document.getElementById('overlay').classList.add('active');
    }

    function openEditTokenModal(token) {
        document.getElementById('token-modal-title').innerText = 'Edit API Token';
        document.getElementById('token-modal-form').action = `/api-tokens/${token.id}`;
        document.getElementById('token-modal-method').value = 'PUT';
        document.getElementById('token-modal-submit').innerText = 'Save Changes';
        document.getElementById('token-name').value = token.name;
        document.getElementById('token-expires-at').value = token.expires_at || '';
        document.getElementById('token-domain-search').value = '';
        const allowed = (token.allowed_domains || []).map(d => d.toLowerCase());
        document.querySelectorAll('.token-domain-checkbox').forEach(cb => {
            cb.checked = allowed.includes(cb.value.toLowerCase());
        });
        filterTokenDomains();
        renderSelectedDomains();
        document.getElementById('token-modal').style.display = 'block';
        document.getElementById('overlay').classList.add('active');
    }

    function closeTokenModal() {
        document.getElementById('token-modal').style.display = 'none';
        if (!document.getElementById('drawer').classList.contains('open')) {
            document.getElementById('overlay').classList.remove('active');
        }
    }
</script>
@endsection
