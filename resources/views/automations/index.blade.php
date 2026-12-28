@extends('layouts.app')

@section('content')
@if(session('success'))
    <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #c3e6cb;">
        {{ session('success') }}
    </div>
@endif

@if($errors->any())
    <div style="background: #f8d7da; color: #721c24; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #f5c6cb;">
        {{ $errors->first() }}
    </div>
@endif

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
    <h2>Device Automations</h2>
    <div style="display: flex; gap: 10px; align-items: center;">
        <div style="background: white; padding: 10px 15px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); font-size: 0.85rem; display: flex; gap: 20px;">
            <div>
                <span style="color: #666;">Scheduler Heartbeat:</span> 
                @if($schedulerLastRun)
                    <strong style="color: {{ \Carbon\Carbon::parse($schedulerLastRun)->isAfter(now()->subMinutes(5)) ? '#27ae60' : '#c0392b' }};">
                        {{ \Carbon\Carbon::parse($schedulerLastRun)->diffForHumans() }}
                    </strong>
                @else
                    <strong style="color: #c0392b;">Never</strong>
                @endif
            </div>
            <div>
                <span style="color: #666;">Last Auto-Cleanup:</span>
                @if($lastCleanup)
                    <strong style="color: #2980b9;" title="{{ $lastCleanup->created_at }}">
                        {{ $lastCleanup->created_at->diffForHumans() }}
                    </strong>
                @else
                    <strong style="color: #888;">No history</strong>
                @endif
            </div>
            <div>
                <span style="color: #666;">Last Archive:</span>
                @if($lastArchive)
                    <strong style="color: #2980b9;" title="{{ $lastArchive->created_at }}">
                        {{ $lastArchive->created_at->diffForHumans() }}
                    </strong>
                @else
                    <strong style="color: #888;">No history</strong>
                @endif
            </div>
        </div>
        <button class="btn btn-primary" onclick="openAddModal()">+ Add Automation</button>
    </div>
</div>

<div class="table-responsive" style="background: white; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); overflow: hidden;">
    <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem;">
        <thead>
            <tr style="background: #f8f9fa; border-bottom: 2px solid #eee; text-align: left;">
                <th style="padding: 12px 15px;">Domain</th>
                <th style="padding: 12px 15px;">Device Type</th>
                <th style="padding: 12px 15px;">Hostname / IP</th>
                <th style="padding: 12px 15px;">Settings</th>
                <th style="padding: 12px 15px; text-align: right;">Actions</th>
            </tr>
        </thead>
        <tbody>
            @foreach($automations as $auto)
                <tr style="border-bottom: 1px solid #eee;">
                    <td style="padding: 12px 15px;">
                        <strong>{{ $auto->domain->name }}</strong>
                        @php
                            $latestCert = $auto->domain->certificates()->where('status', 'issued')->latest()->first();
                            $incomplete = false;
                            if ($latestCert) {
                                // Direct check on model/relationship if possible, or just skip if too expensive here
                                // For now, let's just check if it has an issuer linked
                                if (!$latestCert->is_ca && !$latestCert->issuer_certificate_id) {
                                    $incomplete = true;
                                }
                            }
                        @endphp
                        @if($incomplete)
                            <div style="font-size: 0.75rem; color: #856404; background: #fff3cd; padding: 2px 5px; border-radius: 3px; display: inline-block; margin-left: 10px;" title="This domain has an incomplete certificate chain (missing Root/Intermediate)">
                                ⚠️ Incomplete Chain
                            </div>
                        @endif
                    </td>
                    <td style="padding: 12px 15px;">
                        <span class="tag" style="background: #e9ecef; color: #495057; text-transform: uppercase; font-size: 0.7rem; font-weight: 600;">
                            {{ $auto->type }}
                        </span>
                    </td>
                    <td style="padding: 12px 15px;">{{ $auto->hostname }}</td>
                    <td style="padding: 12px 15px; font-family: monospace; font-size: 0.8rem;">
                        @if($auto->type === 'kemp')
                            Cert: auto_{{ str_replace('*', 'wildcard', str_replace('.', '_', $auto->domain->name)) }}_&lt;id&gt;
                            <br><small style="color: #7f8c8d;">Auto-discovers matching VS</small>
                        @elseif($auto->type === 'fortigate')
                            Roles: 
                            @php
                                $roles = [];
                                if(isset($auto->config['roles']['vpn_ssl']) && $auto->config['roles']['vpn_ssl']) $roles[] = 'SSL-VPN';
                                if(isset($auto->config['roles']['web_ui']) && $auto->config['roles']['web_ui']) $roles[] = 'WebUI';
                                echo !empty($roles) ? implode(', ', $roles) : 'None';
                            @endphp
                        @elseif($auto->type === 'paloalto')
                            @if(!empty($auto->config['profiles_string']))
                                Profiles: {{ $auto->config['profiles_string'] }}
                            @else
                                <span class="badge" style="background:#27ae60; color:white; padding: 2px 6px; border-radius: 4px; font-size: 0.85em;">Auto-discovery</span>
                            @endif
                        @else
                            -
                        @endif
                    </td>
                    <td style="padding: 12px 15px; text-align: right;">
                        <div style="display: flex; gap: 5px; justify-content: flex-end;">
                            <button type="button" class="btn btn-sm" style="background: #2980b9; color: white;" onclick="runDryRun(this, {{ $auto->id }})">Test</button>
                            <form action="{{ route('automations.run', $auto->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary" onclick="return confirm('Upload and REPLACE certificate on device now?')">Run Now</button>
                            </form>
                            <button type="button" class="btn btn-sm" style="background: #34495e; color: white;" onclick="openLogsModal({{ $auto->id }})">Logs</button>
                            <button type="button" class="btn btn-sm" style="background: #f39c12; color: white;" onclick="openEditModal({{ $auto->id }})">Edit</button>
                            <form action="{{ route('automations.destroy', $auto->id) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm" style="background: #c0392b; color: white;" onclick="return confirm('Remove this automation?')">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
            @if($automations->isEmpty())
                <tr>
                    <td colspan="5" style="padding: 30px; text-align: center; color: #888;">No automations configured yet.</td>
                </tr>
            @endif
        </tbody>
    </table>
</div>

<!-- Add Modal -->
<div id="add-modal" class="modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
    <div style="background:white; width:600px; margin:50px auto; padding:30px; border-radius:8px; max-height:90vh; overflow-y:auto;">
        <h3>Add New Automation</h3>
        <form id="add-form" action="{{ route('automations.store') }}" method="POST" autocomplete="off">
            @csrf
            <div style="margin-bottom:15px">
                <label>Domain</label><br>
                <select name="domain_id" id="add-domain-id" required style="width:100%; padding:8px; border:1px solid #ddd;" onchange="checkExistingCert()">
                    <option value="">Select Domain...</option>
                    @foreach($domains as $d)
                        <option value="{{ $d->id }}">{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="margin-bottom:15px">
                <label>Manufacturer</label><br>
                <select name="type" id="add-type" required style="width:100%; padding:8px; border:1px solid #ddd;" onchange="updateFormFields(); checkExistingCert();">
                    <option value="kemp">Kemp Loadmaster</option>
                    <option value="fortigate">Fortigate Firewall</option>
                    <option value="paloalto">Palo Alto Firewall</option>
                </select>
            </div>
            <div style="margin-bottom:15px">
                <label>Hostname / IP Address</label><br>
                <input type="text" name="hostname" id="add-hostname" required autocomplete="off" data-lpignore="true" data-1p-ignore style="width:100%; padding:8px; border:1px solid #ddd;" onchange="checkExistingCert()">
            </div>
            <div style="margin-bottom:15px">
                <label id="password-label">API Key / Password</label><br>
                <input type="password" name="password" id="add-password" required autocomplete="new-password" data-lpignore="true" data-1p-ignore style="width:100%; padding:8px; border:1px solid #ddd;" onchange="checkExistingCert()">
            </div>
            
            <div id="cert-check-warning" style="display:none; background:#fff3cd; color:#856404; padding:10px; border-radius:4px; margin-bottom:15px; border:1px solid #ffeeba; font-size:0.85rem;">
                <!-- Filled by JS -->
            </div>

            <div id="add-extra-fields"></div>

            <div style="text-align:right; margin-top:20px;">
                <button type="button" class="btn" style="background: #2980b9; color: white;" onclick="testConnectivity('add')">Test Connectivity</button>
                <button type="button" class="btn" onclick="closeAddModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Automation</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div id="edit-modal" class="modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
    <div style="background:white; width:600px; margin:50px auto; padding:30px; border-radius:8px; max-height:90vh; overflow-y:auto;">
        <h3>Edit Automation</h3>
        <form id="edit-form" method="POST" autocomplete="off">
            @csrf
            @method('PUT')
            <div style="margin-bottom:15px">
                <label>Domain</label><br>
                <select name="domain_id" id="edit-domain-id" required style="width:100%; padding:8px; border:1px solid #ddd;" onchange="checkExistingCert('edit')">
                    @foreach($domains as $d)
                        <option value="{{ $d->id }}">{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div style="margin-bottom:15px">
                <label>Manufacturer</label><br>
                <select name="type" id="edit-type" required style="width:100%; padding:8px; border:1px solid #ddd;" onchange="updateFormFields('edit'); checkExistingCert('edit');">
                    <option value="kemp">Kemp Loadmaster</option>
                    <option value="fortigate">Fortigate Firewall</option>
                    <option value="paloalto">Palo Alto Firewall</option>
                </select>
            </div>
            <div style="margin-bottom:15px">
                <label>Hostname / IP Address</label><br>
                <input type="text" name="hostname" id="edit-hostname" required autocomplete="off" data-lpignore="true" data-1p-ignore style="width:100%; padding:8px; border:1px solid #ddd;" onchange="checkExistingCert('edit')">
            </div>
            <div style="margin-bottom:15px">
                <label id="edit-password-label">API Key / Password (Leave blank to keep current)</label><br>
                <input type="password" name="password" id="edit-password" autocomplete="new-password" data-lpignore="true" data-1p-ignore style="width:100%; padding:8px; border:1px solid #ddd;" onchange="checkExistingCert('edit')">
            </div>

            <div id="edit-cert-check-warning" style="display:none; background:#fff3cd; color:#856404; padding:10px; border-radius:4px; margin-bottom:15px; border:1px solid #ffeeba; font-size:0.85rem;">
                <!-- Filled by JS -->
            </div>

            <div id="edit-extra-fields"></div>

            <div style="text-align:right; margin-top:20px;">
                <button type="button" class="btn" style="background: #2980b9; color: white;" onclick="testConnectivity('edit')">Test Connectivity</button>
                <button type="button" class="btn" onclick="closeEditModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Automation</button>
            </div>
        </form>
    </div>
</div>

<!-- Logs Modal -->
<div id="logs-modal" class="modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
    <div style="background:white; width:850px; margin:50px auto; padding:30px; border-radius:8px; max-height:90vh; overflow-y:auto;">
        <h3>Automation Logs</h3>
        <div id="logs-content"></div>
        <div style="text-align:right; margin-top:20px;">
            <button type="button" class="btn" onclick="closeLogsModal()">Close</button>
        </div>
    </div>
</div>

<!-- Test Results Modal -->
<div id="test-results-modal" class="modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1001;">
    <div style="background:white; width:800px; margin:50px auto; padding:30px; border-radius:8px; max-height:90vh; overflow-y:auto;">
        <h3>Dry-run Results</h3>
        <div id="test-results-content" style="background:#f8f9fa; padding:15px; border-radius:4px; border:1px solid #ddd; font-family:monospace; font-size:0.85rem; white-space:pre-wrap; overflow-x:auto; user-select: text;"></div>
        <div style="text-align:right; margin-top:20px;">
            <button type="button" class="btn" onclick="closeTestResultsModal()">Close</button>
        </div>
    </div>
</div>

<script>
    function openAddModal() {
        document.getElementById('add-password').value = '';
        const warningBox = document.getElementById('cert-check-warning');
        warningBox.style.display = 'none';
        warningBox.textContent = '';
        document.getElementById('add-modal').style.display = 'block';
        updateFormFields();
    }
    function closeAddModal() {
        document.getElementById('add-modal').style.display = 'none';
    }

    function closeTestResultsModal() {
        document.getElementById('test-results-modal').style.display = 'none';
    }

    function checkExistingCert(mode = 'add') {
        const domainId = document.getElementById(mode + '-domain-id').value;
        const type = document.getElementById(mode + '-type').value;
        const hostname = document.getElementById(mode + '-hostname').value;
        const password = document.getElementById(mode + '-password').value;
        const warningBox = document.getElementById(mode === 'add' ? 'cert-check-warning' : 'edit-cert-check-warning');

        if (!domainId || !type || !hostname) {
            warningBox.style.display = 'none';
            return;
        }

        warningBox.style.display = 'block';
        warningBox.innerHTML = 'Checking device for existing certificate...';

        fetch('{{ route("automations.check-cert") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ domain_id: domainId, type: type, hostname: hostname, password: password })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                warningBox.innerHTML = data.message;
            } else {
                warningBox.textContent = 'Could not verify device status: ' + data.message;
            }
        })
        .catch(err => {
            warningBox.innerHTML = 'Error checking device status.';
        });
    }

    function testConnectivity(mode = 'add') {
        const type = document.getElementById(mode + '-type').value;
        const hostname = document.getElementById(mode + '-hostname').value;
        const password = document.getElementById(mode + '-password').value;
        const warningBox = document.getElementById(mode === 'add' ? 'cert-check-warning' : 'edit-cert-check-warning');

        if (!type || !hostname || !password) {
            alert('Please provide type, hostname and API key/password.');
            return;
        }

        warningBox.style.display = 'block';
        warningBox.innerHTML = 'Testing connectivity...';

        fetch('{{ route("automations.test") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ type: type, hostname: hostname, password: password })
        })
        .then(res => res.json())
        .then(data => {
            warningBox.innerHTML = '';
            const span = document.createElement('span');
            if (data.success) {
                const hasWarnings = Array.isArray(data.warnings) && data.warnings.length > 0;
                span.style.color = hasWarnings ? '#856404' : '#27ae60';
                span.textContent = (hasWarnings ? '⚠️ ' : '✅ ') + data.message + ' (Found ' + data.count + ' certificates)';
                warningBox.appendChild(span);

                if (data.permissions && typeof data.permissions === 'object') {
                    const list = document.createElement('ul');
                    list.style.margin = '8px 0 0 18px';
                    list.style.padding = '0';
                    list.style.lineHeight = '1.5';

                    Object.values(data.permissions).forEach(perm => {
                        const li = document.createElement('li');
                        let icon = 'ℹ️';
                        let color = '#64748b';
                        if (perm.ok === true) {
                            icon = '✅';
                            color = '#27ae60';
                        } else if (perm.ok === false) {
                            icon = '❌';
                            color = '#c0392b';
                        }
                        li.style.color = color;
                        li.textContent = icon + ' ' + perm.label + (perm.message ? ' — ' + perm.message : '');
                        list.appendChild(li);
                    });

                    warningBox.appendChild(list);
                }
            } else {
                span.style.color = '#c0392b';
                span.textContent = '❌ ' + data.message;
                warningBox.appendChild(span);
            }
        })
        .catch(err => {
            warningBox.innerHTML = '<span style="color:#c0392b">❌ Error testing connectivity.</span>';
        });
    }

    function updateFormFields(mode = 'add') {
        const type = document.getElementById(mode + '-type').value;
        const container = document.getElementById(mode + '-extra-fields');
        const pwdLabel = document.getElementById(mode + '-password-label') || document.getElementById('password-label');
        
        let html = '';
        if (type === 'kemp') {
            pwdLabel.innerText = 'API Key / Password';
            html = `
                <input type="hidden" name="config[mode]" value="auto_discovery">
                <div style="margin-bottom:15px; background: #e8f4fd; padding: 10px; border-radius: 4px; border-left: 4px solid #3498db; font-size: 0.85rem; color: #2c3e50;">
                    ℹ️ <strong>Auto-Discovery Enabled:</strong> Certificates are uploaded as <code>auto_&lt;domain&gt;_&lt;id&gt;</code> and automatically attached to all Virtual Services referencing this certificate naming method. Expired previous certificates are automatically pruned once unbound.
                </div>
                <details style="margin-bottom:15px; background:#f8f9fa; padding:10px 12px; border-radius:4px; border:1px solid #e2e8f0; font-size:0.82rem; color:#334155;">
                    <summary style="cursor:pointer; font-weight:600; color:#2c3e50;">Required Kemp LoadMaster API Permissions</summary>
                    <ul style="margin:8px 0 0 18px; padding:0; line-height:1.5;">
                        <li><strong>API Access:</strong> Enabled (uses API v2 endpoint <code>/accessv2</code>).</li>
                        <li><strong>Certificates:</strong> Read, upload, and delete certificates (<code>listcert</code>, <code>readcert</code>, <code>addcert</code>, <code>delcert</code>).</li>
                        <li><strong>Virtual Services:</strong> Read and modify Virtual Services to update <code>CertFile</code> (<code>listvs</code>, <code>modvs</code>).</li>
                    </ul>
                </details>
            `;
        } else if (type === 'fortigate') {
            pwdLabel.innerText = 'API Key';
            html = `
                <div style="margin-bottom:15px">
                    <label>Port (Default 443)</label><br>
                    <input type="number" name="config[port]" value="443" required style="width:100%; padding:8px; border:1px solid #ddd;">
                </div>
                <div style="margin-bottom:15px">
                    <label>Apply to Roles:</label><br>
                    <label><input type="checkbox" name="config[roles][vpn_ssl]" value="1" checked> SSL-VPN Certificate</label><br>
                    <label><input type="checkbox" name="config[roles][web_ui]" value="1"> Admin WebUI Certificate</label>
                </div>
                <details style="margin-bottom:15px; background:#f8f9fa; padding:10px 12px; border-radius:4px; border:1px solid #e2e8f0; font-size:0.82rem; color:#334155;">
                    <summary style="cursor:pointer; font-weight:600; color:#2c3e50;">Required FortiGate REST API Permissions</summary>
                    <ul style="margin:8px 0 0 18px; padding:0; line-height:1.5;">
                        <li><strong>Certificates (Read/Write):</strong> Import via <code>/api/v2/monitor/vpn-certificate/local/import</code> (<code>scope: global</code>) and read/delete via <code>/api/v2/cmdb/certificate/local/</code> (VDOM <code>root</code>).</li>
                        <li><strong>SSL-VPN Settings (Read/Write):</strong> Required if <em>SSL-VPN Certificate</em> is enabled (<code>/api/v2/cmdb/vpn.ssl/settings/</code>).</li>
                        <li><strong>System Global (Read/Write):</strong> Required if <em>Admin WebUI Certificate</em> is enabled (<code>/api/v2/cmdb/system/global/</code>).</li>
                        <li><em>Note:</em> Global-scope certificate import typically requires a REST API admin profile with global/super_admin scope depending on FortiOS version.</li>
                    </ul>
                </details>
            `;
        } else if (type === 'paloalto') {
            pwdLabel.innerText = 'API Key';
            html = `
                <div style="margin-bottom:15px">
                    <label>SSL/TLS Service Profile Names (Optional, auto-discovery enabled)</label><br>
                    <input type="text" name="config[profiles_string]" placeholder="Optional: Leave blank for auto-discovery, or specify profiles" style="width:100%; padding:8px; border:1px solid #ddd;">
                    <small style="color: #666; font-size: 0.85em; display:block; margin-top:4px;">
                        Auto-discovers profiles & decryption rules referencing <code>auto_&lt;domain&gt;_*</code>. Specific profile names can be added optionally.
                    </small>
                </div>
                <details style="margin-bottom:15px; background:#f8f9fa; padding:10px 12px; border-radius:4px; border:1px solid #e2e8f0; font-size:0.82rem; color:#334155;">
                    <summary style="cursor:pointer; font-weight:600; color:#2c3e50;">Required Palo Alto (PAN-OS) API Permissions</summary>
                    <div style="margin-top:8px; line-height:1.5;">
                        <strong>Admin Role Profile &rarr; XML API tab:</strong>
                        <ul style="margin:4px 0 6px 18px; padding:0;">
                            <li><strong>Configuration:</strong> Read/Write (certificates, SSL/TLS service profiles in <code>shared</code>/<code>vsys1</code>, decryption rules).</li>
                            <li><strong>Import:</strong> Enabled (required for <code>type=import&amp;category=keypair</code>).</li>
                            <li><strong>Operational Requests:</strong> Enabled (required to poll commit jobs via <code>&lt;show&gt;&lt;jobs&gt;&lt;id&gt;</code>).</li>
                            <li><strong>Commit:</strong> Enabled (two commits run per deployment).</li>
                        </ul>
                        <strong>Web UI / Scope permissions:</strong>
                        <ul style="margin:4px 0 0 18px; padding:0;">
                            <li>Read/Write: <em>Device &rarr; Certificate Management &rarr; Certificates</em>, <em>SSL/TLS Service Profile</em>, and <em>Policies &rarr; Decryption</em>.</li>
                            <li>Commit rights for Device/Network/Objects/Policies.</li>
                        </ul>
                    </div>
                </details>
            `;
        }
        container.innerHTML = html;
    }

    function openEditModal(id) {
        fetch(`/automations/${id}`, {
            headers: {
                'Accept': 'application/json'
            }
        })
            .then(res => res.json())
            .then(data => {
                const auto = data.automation;
                document.getElementById('edit-form').action = `/automations/${id}`;
                document.getElementById('edit-domain-id').value = auto.domain_id;
                document.getElementById('edit-type').value = auto.type;
                document.getElementById('edit-hostname').value = auto.hostname;
                document.getElementById('edit-password').value = '';
                const warningBox = document.getElementById('edit-cert-check-warning');
                warningBox.style.display = 'none';
                warningBox.textContent = '';
                
                updateFormFields('edit');
                
                // Fill extra fields
                if (auto.type === 'kemp') {
                    // Auto-discovery mode: no extra fields required
                } else if (auto.type === 'fortigate') {
                    document.querySelector('[name="config[port]"]').value = auto.config.port || 443;
                    document.querySelector('[name="config[roles][vpn_ssl]"]').checked = !!auto.config.roles?.vpn_ssl;
                    document.querySelector('[name="config[roles][web_ui]"]').checked = !!auto.config.roles?.web_ui;
                } else if (auto.type === 'paloalto') {
                    document.querySelector('[name="config[profiles_string]"]').value = auto.config.profiles_string || '';
                }

                document.getElementById('edit-modal').style.display = 'block';
            });
    }

    function closeEditModal() {
        document.getElementById('edit-modal').style.display = 'none';
    }

    function openLogsModal(id) {
        fetch(`/automations/${id}`, {
            headers: {
                'Accept': 'application/json'
            }
        })
            .then(res => res.json())
            .then(data => {
                const logs = data.logs;
                const container = document.getElementById('logs-content');
                container.innerHTML = '';

                const table = document.createElement('table');
                table.style.width = '100%';
                table.style.borderCollapse = 'collapse';

                const headerRow = document.createElement('tr');
                headerRow.style.background = '#eee';
                ['Date', 'Status', 'Message / Details'].forEach(label => {
                    const th = document.createElement('th');
                    th.style.padding = '10px';
                    th.style.textAlign = 'left';
                    th.textContent = label;
                    headerRow.appendChild(th);
                });
                table.appendChild(headerRow);

                logs.forEach(log => {
                    let color = '#27ae60';
                    if (log.status === 'failure' || log.status === 'error') color = '#c0392b';
                    if (log.status === 'warning') color = '#f39c12';

                    const tr = document.createElement('tr');
                    tr.style.borderBottom = '1px solid #ddd';

                    const dateTd = document.createElement('td');
                    dateTd.style.padding = '10px';
                    dateTd.style.whiteSpace = 'nowrap';
                    dateTd.style.verticalAlign = 'top';
                    dateTd.textContent = new Date(log.created_at).toLocaleString();
                    tr.appendChild(dateTd);

                    const statusTd = document.createElement('td');
                    statusTd.style.padding = '10px';
                    statusTd.style.verticalAlign = 'top';
                    const badge = document.createElement('span');
                    badge.className = 'tag';
                    badge.style.background = color;
                    badge.style.color = 'white';
                    badge.textContent = log.status;
                    statusTd.appendChild(badge);
                    tr.appendChild(statusTd);

                    const msgTd = document.createElement('td');
                    msgTd.style.padding = '10px';
                    const msgEl = document.createElement('strong');
                    msgEl.textContent = log.message;
                    msgTd.appendChild(msgEl);

                    const hasDetails = log.details !== null && log.details !== undefined &&
                        (typeof log.details !== 'object' || Object.keys(log.details).length > 0);

                    if (hasDetails) {
                        if (log.details.error) {
                            const errDiv = document.createElement('div');
                            errDiv.style.cssText = 'font-size:0.75rem; color:#c0392b; margin-top:5px;';
                            const errLabel = document.createElement('strong');
                            errLabel.textContent = 'Error: ';
                            errDiv.appendChild(errLabel);
                            errDiv.appendChild(document.createTextNode(String(log.details.error)));
                            msgTd.appendChild(errDiv);
                        }

                        if (Array.isArray(log.details.warnings) && log.details.warnings.length > 0) {
                            const warnDiv = document.createElement('div');
                            warnDiv.style.cssText = 'font-size:0.75rem; color:#856404; margin-top:5px;';
                            const warnLabel = document.createElement('strong');
                            warnLabel.textContent = 'Warnings: ';
                            warnDiv.appendChild(warnLabel);
                            warnDiv.appendChild(document.createTextNode(log.details.warnings.join('; ')));
                            msgTd.appendChild(warnDiv);
                        }

                        const detailsEl = document.createElement('details');
                        detailsEl.style.cssText = 'margin-top:5px; font-size:0.8rem; color:#666;';

                        const summaryEl = document.createElement('summary');
                        summaryEl.style.cssText = 'cursor:pointer; color:#3498db;';
                        summaryEl.textContent = 'Details';
                        detailsEl.appendChild(summaryEl);

                        const preEl = document.createElement('pre');
                        preEl.style.cssText = 'margin-top:5px; padding:6px; background:#f8f9fa; border:1px solid #eee; border-radius:4px; font-size:0.75rem; overflow-x:auto; white-space:pre-wrap; user-select:text;';
                        preEl.textContent = JSON.stringify(log.details, null, 2);
                        detailsEl.appendChild(preEl);

                        msgTd.appendChild(detailsEl);
                    }

                    tr.appendChild(msgTd);
                    table.appendChild(tr);
                });

                if (logs.length === 0) {
                    const emptyRow = document.createElement('tr');
                    const emptyTd = document.createElement('td');
                    emptyTd.colSpan = 3;
                    emptyTd.style.padding = '20px';
                    emptyTd.style.textAlign = 'center';
                    emptyTd.textContent = 'No logs yet.';
                    emptyRow.appendChild(emptyTd);
                    table.appendChild(emptyRow);
                }

                container.appendChild(table);
                document.getElementById('logs-modal').style.display = 'block';
            });
    }

    function closeLogsModal() {
        document.getElementById('logs-modal').style.display = 'none';
    }

    function runDryRun(btn, id) {
        const originalText = btn.innerText;
        btn.innerText = 'Testing...';
        btn.disabled = true;

        fetch(`/automations/${id}/test`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        })
            .then(res => {
                return res.text().then(text => {
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('Non-JSON response:', text);
                        const errorMsg = text.includes('<!DOCTYPE') || text.includes('<html') 
                            ? 'Server returned HTML instead of JSON. This might be a session timeout or a server error.'
                            : 'Invalid JSON response.';
                        throw new Error(errorMsg);
                    }
                });
            })
            .then(data => {
                if (data.success) {
                    document.getElementById('test-results-content').innerText = JSON.stringify(data.status, null, 2);
                    document.getElementById('test-results-modal').style.display = 'block';
                } else {
                    alert('Check failed: ' + data.message);
                }
            })
            .catch(err => {
                alert('Error: ' + err.message);
            })
            .finally(() => {
                btn.innerText = originalText;
                btn.disabled = false;
            });
    }
</script>
@endsection
