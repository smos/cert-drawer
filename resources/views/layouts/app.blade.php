<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate Drawer</title>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <style>
        * {
            box-sizing: border-box;
        }

        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --accent: #3498db;
            --bg: #f4f7f6;
            --text: #333;
            --white: #fff;
            --border: #ddd;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            background-color: var(--bg);
            color: var(--text);
            display: flex;
            height: 100vh;
            overflow: hidden;
        }

        nav {
            width: 250px;
            background-color: var(--primary);
            color: var(--white);
            padding: 20px;
            display: flex;
            flex-direction: column;
        }

        nav h1 {
            font-size: 1.5rem;
            margin-bottom: 30px;
            border-bottom: 1px solid var(--secondary);
            padding-bottom: 10px;
        }

        nav a {
            color: var(--white);
            text-decoration: none;
            padding: 10px 0;
            border-bottom: 1px solid var(--secondary);
        }

        nav a:hover {
            color: var(--accent);
        }

        main {
            flex: 1;
            padding: 40px;
            overflow-y: auto;
            position: relative;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .container-fluid {
            max-width: 1600px;
            margin: 0 auto;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .domain-list {
            list-style: none;
            padding: 0;
        }

        .domain-item {
            background: var(--white);
            padding: 15px 20px;
            margin-bottom: 10px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: transform 0.2s;
        }

        .domain-item:hover {
            transform: translateX(5px);
            border-left: 4px solid var(--accent);
        }

        .tag {
            font-size: 0.75rem;
            padding: 2px 8px;
            border-radius: 12px;
            margin-left: 5px;
            background: #eee;
        }

        .tag.server { background: #d1ecf1; color: #0c5460; }
        .tag.client { background: #d4edda; color: #155724; }

        /* Drawer Styles */
        #drawer {
            position: fixed;
            top: 0;
            right: -800px;
            width: 700px;
            height: 100%;
            background: var(--white);
            box-shadow: -5px 0 15px rgba(0,0,0,0.1);
            transition: right 0.3s ease-in-out;
            padding: 30px 30px 80px 30px;
            overflow-y: auto;
            z-index: 1000;
        }

        #drawer.open {
            right: 0;
        }

        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.3);
            display: none;
            z-index: 999;
        }

        .overlay.active {
            display: block;
        }

        .btn {
            padding: 8px 16px;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            font-weight: 600;
        }

        .btn-primary { background: var(--accent); color: white; }
        .btn-sm { padding: 4px 8px; font-size: 0.85rem; }

        .cert-history {
            margin-top: 20px;
        }

        .cert-item {
            border: 1px solid var(--border);
            padding: 15px;
            margin-bottom: 10px;
            border-radius: 4px;
        }

        .cert-item h4 { margin: 0 0 10px 0; }

        .collapsible {
            display: none;
            padding-top: 10px;
            border-top: 1px dashed var(--border);
        }

        .collapsible.active { display: block; }
    </style>
</head>
<body>
    <nav>
        <h1 style="cursor: pointer;" onclick="window.location.href='{{ route('dashboard') }}'">Cert Drawer</h1>
        @auth
            <a href="{{ route('dashboard') }}">Dashboard</a>
            <a href="{{ route('domains.index') }}">Domains</a>
            <a href="{{ route('domains.authorities') }}">Authorities</a>
            @if(Auth::user()->hasAccessTo('auth'))
                <a href="{{ route('auth.settings.index') }}">Authentication</a>
            @endif
            @if(Auth::user()->hasAccessTo('settings'))
                <a href="{{ route('settings.index') }}">General Settings</a>
            @endif
            @if(Auth::user()->hasAccessTo('dns'))
                <a href="{{ route('dns.health') }}">DNS Health</a>
            @endif
            @if(Auth::user()->hasAccessTo('cert_health'))
                <a href="{{ route('cert-health.index') }}">Cert Health</a>
            @endif
            @if(Auth::user()->hasAccessTo('entra'))
                <a href="{{ route('entra.index') }}">Entra ID Apps</a>
            @endif
            @if(Auth::user()->hasAccessTo('automations'))
                <a href="{{ route('automations.index') }}">Automations</a>
            @endif
            @if(Auth::user()->hasAccessTo('api_tokens'))
                <a href="{{ route('api-tokens.index') }}">API Tokens</a>
            @endif
            @if(Auth::user()->hasAccessTo('audit'))
                <a href="{{ route('audit.index') }}">Audit Logs</a>
            @endif
            <div style="margin-top: auto; padding-top: 20px; border-top: 1px solid var(--secondary);">
                <div style="font-size: 0.85rem; color: #888; margin-bottom: 10px;">Logged in as:</div>
                <div style="font-weight: 600; margin-bottom: 15px;">{{ Auth::user()->name }}</div>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" onclick="localStorage.removeItem('certdrawer_last_activity')" class="btn btn-sm" style="width: 100%; background: #c0392b; color: white;">Logout</button>
                </form>
                <div style="font-size: 0.7rem; color: #666; margin-top: 15px; text-align: center;">
                    Build: {{ config('app.build_date') }}
                </div>
            </div>
        @else
            <a href="{{ route('login') }}">Login</a>
        @endauth
    </nav>

    <main>
        <div class="{{ $containerClass ?? 'container' }}">
            @yield('content')
        </div>
    </main>

    <div id="drawer">
        <div id="drawer-content"></div>
    </div>
    
    <div id="csr-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:30px; box-shadow:0 0 20px rgba(0,0,0,0.5); z-index:1100; border-radius:8px; width:600px;">
        <h3>Certificate Signing Request</h3>
        <textarea id="csr-text" readonly style="width:100%; height:300px; font-family:monospace; padding:10px; border:1px solid #ddd;"></textarea>
        <div style="margin-top:15px; text-align:right;">
            <button class="btn btn-primary" onclick="copyCsr()">Copy to Clipboard</button>
            <button class="btn" onclick="document.getElementById('csr-modal').style.display='none'">Close</button>
        </div>
    </div>

    <div id="csr-config-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:30px; box-shadow:0 0 20px rgba(0,0,0,0.5); z-index:1100; border-radius:8px; width:600px;">
        <h3>Preview CSR Configuration</h3>
        <p style="font-size: 0.85rem; color: #666;">Review and edit the OpenSSL configuration before generating the CSR.</p>
        <textarea id="csr-config-text" style="width:100%; height:300px; font-family:monospace; padding:10px; border:1px solid #ddd;"></textarea>
        <div style="margin-top:15px; text-align:right;">
            <button class="btn btn-primary" id="csr-config-generate">Generate CSR</button>
            <button class="btn" onclick="document.getElementById('csr-config-modal').style.display='none'; if(!drawer.classList.contains('open')) overlay.classList.remove('active');">Cancel</button>
        </div>
    </div>

    <div id="toast-container" style="position: fixed; top: 20px; right: 20px; z-index: 9999; display: flex; flex-direction: column; gap: 10px; max-width: 420px; pointer-events: none;"></div>

    <div id="password-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:30px; box-shadow:0 0 20px rgba(0,0,0,0.5); z-index:1200; border-radius:8px; width:400px; box-sizing:border-box;">
        <h3 id="password-modal-title" style="margin-top:0;">Enter Password</h3>
        <div id="password-modal-error" style="display:none; background:#f8d7da; color:#721c24; border:1px solid #f5c6cb; border-left:4px solid #dc3545; padding:8px 12px; border-radius:4px; margin-bottom:12px; font-size:0.85rem; word-break:break-word;"></div>
        <input type="password" id="password-modal-input" style="width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; margin-bottom:15px; box-sizing:border-box;" autocomplete="new-password">
        <div style="text-align:right;">
            <button class="btn" id="password-modal-cancel">Cancel</button>
            <button class="btn btn-primary" id="password-modal-submit">Submit</button>
        </div>
    </div>

    <div id="text-prompt-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:30px; box-shadow:0 0 20px rgba(0,0,0,0.5); z-index:1200; border-radius:8px; width:500px;">
        <h3 id="text-prompt-modal-title">Enter Content</h3>
        <input type="text" id="text-prompt-modal-input-single" style="display:none; width:100%; padding:10px; border:1px solid #ddd; border-radius:4px; margin-bottom:15px;">
        <textarea id="text-prompt-modal-input" style="display:none; width:100%; height:200px; padding:10px; border:1px solid #ddd; border-radius:4px; margin-bottom:15px; font-family:monospace;"></textarea>
        <div style="text-align:right;">
            <button class="btn" id="text-prompt-modal-cancel">Cancel</button>
            <button class="btn btn-primary" id="text-prompt-modal-submit">Submit</button>
        </div>
    </div>

    <div id="fulfillment-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:30px; box-shadow:0 0 20px rgba(0,0,0,0.5); z-index:1200; border-radius:8px; width:440px;">
        <h3>Choose Fulfillment Method</h3>
        <div style="display:flex; flex-direction:column; gap:10px; margin-bottom:20px;">
            <button class="btn btn-primary" id="fulfill-adcs">Active Directory CS (ADCS)</button>
            <button class="btn btn-primary" id="fulfill-acme-dv" style="display:flex; justify-content:space-between; align-items:center;">
                <span>ACME (Networking4all)</span>
                <span style="font-size:0.75rem; background:rgba(255,255,255,0.25); padding:2px 8px; border-radius:4px;">DV (Domain)</span>
            </button>
            <button class="btn btn-primary" id="fulfill-acme-ov" style="display:flex; justify-content:space-between; align-items:center; background:#0284c7;">
                <span>ACME (Networking4all)</span>
                <span style="font-size:0.75rem; background:rgba(255,255,255,0.25); padding:2px 8px; border-radius:4px;">OV (Organization)</span>
            </button>
            <button class="btn btn-primary" id="fulfill-manual">Manual Upload (PEM)</button>
        </div>
        <div style="text-align:right;">
            <button class="btn" onclick="document.getElementById('fulfillment-modal').style.display='none'; if(!drawer.classList.contains('open')) overlay.classList.remove('active');">Cancel</button>
        </div>
    </div>

    <div id="details-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:30px; box-shadow:0 0 20px rgba(0,0,0,0.5); z-index:1100; border-radius:8px; width:600px; max-height: 80vh; overflow-y: auto;">
        <h3>Certificate Details</h3>
        <div id="details-content"></div>
        <div style="margin-top:15px; text-align:right;">
            <button class="btn" onclick="document.getElementById('details-modal').style.display='none'; if(!drawer.classList.contains('open')) overlay.classList.remove('active');">Close</button>
        </div>
    </div>

    <div id="acme-processing-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:white; padding:30px; box-shadow:0 0 25px rgba(0,0,0,0.5); z-index:1200; border-radius:8px; width:560px; max-width:92vw; max-height:85vh; overflow-y:auto; box-sizing:border-box; text-align:center;">
        <h3 id="acme-modal-title" style="margin-top:0;">Processing ACME Request</h3>
        <div id="acme-spinner" style="margin: 20px auto; border: 4px solid #f3f3f3; border-top: 4px solid #3498db; border-radius: 50%; width: 40px; height: 40px; animation: spin 2s linear infinite;"></div>
        <div id="acme-status" style="font-size: 0.95rem; line-height: 1.5; word-break: break-word;">Starting verification...</div>
        <p id="acme-subtext" style="font-size: 0.8rem; color: #888; margin-top: 15px;">This can take up to 5 minutes. Please do not close this window.</p>
        <div id="acme-error-actions" style="display:none; margin-top: 20px; text-align: right;">
             <button class="btn" id="acme-recheck-btn" style="display:none; margin-right: 8px;">Check Status Again</button>
             <button class="btn btn-primary" onclick="document.getElementById('acme-processing-modal').style.display='none'; if(!drawer.classList.contains('open')) overlay.classList.remove('active');">Close</button>
        </div>
    </div>

    <style>
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    </style>

    <div class="overlay" id="overlay"></div>

    <script>
        const drawer = document.getElementById('drawer');
        const overlay = document.getElementById('overlay');
        const drawerContent = document.getElementById('drawer-content');

        function getIssuerColor(issuer) {
            if (!issuer || issuer === 'N/A' || issuer === 'Unknown') return '#95a5a6';
            let name = issuer.split(',')[0].replace('CN=', '').trim();
            let sum = 0;
            for (let i = 0; i < name.length; i++) {
                sum += name.charCodeAt(i) * (i + 1);
            }
            const colors = [
                '#3498db', '#9b59b6', '#2c3e50', '#e91e63', '#00bcd4',
                '#673ab7', '#3f51b5', '#2196f3', '#795548', '#607d8b'
            ];
            return colors[sum % colors.length];
        }

        function openDrawer(domainId, certIdToOpen = null) {
            fetch(`/domains/${domainId}`)
                .then(res => {
                    if (!res.ok) throw new Error('Network response was not ok');
                    return res.json();
                })
                .then(data => {
                    try {
                        renderDrawer(data.domain, data.global_groups, data.is_admin, data.is_ca_domain);
                        drawer.classList.add('open');
                        overlay.classList.add('active');

                        if (certIdToOpen) {
                            // Small delay to ensure render is complete before we try to scroll/expand
                            setTimeout(() => {
                                showCertificateDetails(certIdToOpen);
                            }, 100);
                        }
                    } catch (e) {
                        console.error('Render Error:', e);
                        alert('Error rendering drawer: ' + e.message);
                    }
                })
                .catch(err => {
                    console.error('Fetch Error:', err);
                    alert('Error loading domain details: ' + err.message);
                });
        }

        window.onload = function() {
            const urlParams = new URLSearchParams(window.location.search);
            const openDomainId = urlParams.get('open_domain');
            const openCertId = urlParams.get('open_cert');

            if (openDomainId) {
                openDrawer(openDomainId, openCertId);
            }
        }

        function closeDrawer() {
            drawer.classList.remove('open');
            overlay.classList.remove('active');
        }

        overlay.onclick = closeDrawer;

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && document.activeElement.id === 'new-tag-name') {
                const domainId = document.querySelector('#drawer h2').getAttribute('data-id');
                if (domainId) addTag(domainId);
            }
        });

        function addTag(domainId) {
            const name = document.getElementById('new-tag-name').value;
            const type = document.getElementById('new-tag-type').value;

            if (!name) return;

            fetch(`/domains/${domainId}/tags`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ name, type })
            })
            .then(res => res.json())
            .then(data => {
                openDrawer(domainId);
            });
        }

        function removeTag(tagId, domainId) {
            if (!confirm('Remove this tag?')) return;

            fetch(`/tags/${tagId}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(() => {
                openDrawer(domainId);
            });
        }

        function renderDrawer(domain, globalGroups = [], isAdmin = false, isCaDomain = false) {
            let html = `
                <div style="margin-bottom: 25px;">
                    <div style="display:flex; justify-content:space-between; align-items:start; margin-bottom: 10px;">
                        <h2 data-id="${domain.id}" style="margin:0; overflow-wrap: break-word; word-break: break-word; max-width: 80%;">${domain.name} ${domain.is_enabled ? '' : '<small style="color:#e74c3c">(Disabled)</small>'}</h2>
                        <button onclick="closeDrawer()" class="btn">Close</button>
                    </div>
                    <div style="display:flex; gap:5px; flex-wrap:wrap;">
                        ${(!domain.name.startsWith('*.') && !isCaDomain) ? `
                        <button class="btn btn-sm" 
                                style="background:${domain.dns_monitored ? '#27ae60' : '#7f8c8d'}; color:white;"
                                onclick="toggleDnsMonitoring(${domain.id})">
                            DNS Mon: ${domain.dns_monitored ? 'ON' : 'OFF'}
                        </button>
                        <button class="btn btn-sm" 
                                style="background:${domain.cert_monitored ? '#27ae60' : '#7f8c8d'}; color:white;"
                                onclick="toggleCertMonitoring(${domain.id})">
                            Cert Mon: ${domain.cert_monitored ? 'ON' : 'OFF'}
                        </button>
                        <button class="btn btn-sm" onclick="refreshDomainDns(${domain.id})" title="Check DNS records now">
                            Refresh DNS
                        </button>
                        <button class="btn btn-sm" onclick="refreshDomainCertHealth(${domain.id})" title="Check Live TLS Certificate now">
                            Live Cert
                        </button>
                        ` : ''}
                        <button class="btn btn-sm ${domain.is_enabled ? 'btn-danger' : 'btn-primary'}" 
                                style="${domain.is_enabled ? 'background:#e74c3c; color:white;' : ''}"
                                onclick="toggleDomainStatus(${domain.id})">
                            ${domain.is_enabled ? 'Disable' : 'Enable'}
                        </button>
                    </div>
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label style="font-weight: 600; font-size: 0.85rem; display:block; margin-bottom:5px;">Notes</label>
                    <textarea id="domain-notes" style="width:100%; height:60px; padding:8px; border:1px solid #ddd; border-radius:4px; font-family:inherit; font-size:0.9rem;">${domain.notes || ''}</textarea>
                    <div style="text-align:right; margin-top:5px; display: flex; align-items: center; justify-content: flex-end; gap: 10px;">
                        <span id="notes-saved-indicator" style="color: #27ae60; font-size: 0.85rem; display: none; font-weight: 600;">✓ Saved!</span>
                        <button class="btn btn-sm btn-primary" onclick="saveNotes(${domain.id})">Save Notes</button>
                    </div>
                </div>

                <div id="tag-container" style="margin-bottom:10px; display:flex; flex-wrap:wrap; gap:5px;">
                    ${(domain.tags || []).map(t => `<span class="tag ${t.type}" onclick="removeTag(${t.id}, ${domain.id})" title="Click to remove">${t.name} <small>&times;</small></span>`).join('')}
                </div>
                <div style="display:flex; gap:5px; margin-bottom:15px;">
                    <input type="text" id="new-tag-name" placeholder="Add tag (e.g. Server A)" style="flex:1; padding:5px; border:1px solid #ddd;" autocomplete="off">
                    <select id="new-tag-type" style="padding:5px;">
                        <option value="server">Private/Public (Server)</option>
                        <option value="client">Public only (Client)</option>
                    </select>
                    <button class="btn btn-sm btn-primary" onclick="addTag(${domain.id})">Add</button>
                </div>

                ${isAdmin ? `
                <div style="margin-bottom:20px; border: 1px solid #eee; padding: 15px; border-radius: 4px; background: #fafafa;">
                    <label style="font-weight: 600; font-size: 0.85rem; display:block; margin-bottom:10px;">Domain Access Groups</label>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        ${globalGroups.length === 0 ? '<p style="font-size:0.8rem; color:#888;">No LDAP groups configured in Settings.</p>' : ''}
                        ${globalGroups.map(dn => {
                            const cn = dn.split(',')[0].replace('CN=', '');
                            const isActive = (domain.allowed_groups || []).includes(dn);
                            return `
                                <button class="btn btn-sm group-toggle-btn" 
                                        data-dn="${dn}"
                                        data-domain-id="${domain.id}"
                                        data-current='${JSON.stringify(domain.allowed_groups || [])}'
                                        style="background: ${isActive ? '#3498db' : '#eee'}; color: ${isActive ? 'white' : '#333'}; border: 1px solid ${isActive ? '#2980b9' : '#ddd'};">
                                    ${cn}
                                </button>
                            `;
                        }).join('')}
                    </div>
                    <p style="font-size: 0.75rem; color: #888; margin-top: 10px;">If no groups are selected, the domain is visible to all authenticated users.</p>
                </div>
                ` : ''}
                <hr>
                
                <div id="request-form" style="background:#f9f9f9; padding:15px; border-radius:8px; margin-bottom:20px">
                    <h4>Request New Certificate</h4>
                    <form onsubmit="previewCsr(event, ${domain.id})">
                        <div style="margin-bottom:10px;">
                            <label><input type="radio" name="csr_option" value="auto" checked> Automatic CSR (from template)</label><br>
                            <label><input type="radio" name="csr_option" value="custom"> Custom CSR (define SANs, etc.)</label><br>
                            <label><input type="radio" name="csr_option" value="upload"> Upload Existing CSR</label>
                        </div>
                        <div id="custom-csr-options" style="display:none; margin-bottom:10px;">
                            <label>Common Name:</label><input type="text" id="csr-cn" value="${domain.name}" style="width:100%; padding:8px; border:1px solid #ddd; margin-bottom:5px;" autocomplete="off"><br>
                            <label>Subject Alternative Names (comma separated):</label><textarea id="csr-sans" placeholder="example.com,www.example.com" style="width:100%; padding:8px; border:1px solid #ddd;" autocomplete="off"></textarea>
                        </div>
                        <div id="upload-csr-options" style="display:none; margin-bottom:10px;">
                            <label>Paste CSR here:</label><textarea id="uploaded-csr" placeholder="-----BEGIN CERTIFICATE REQUEST-----..." style="width:100%; height:100px; padding:8px; border:1px solid #ddd;"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary" style="width:100%; padding: 12px; font-size: 1rem;">Generate/Upload CSR</button>
                    </form>
                </div>

                <h3>Certificate History</h3>
                <div class="cert-history">
                    ${(domain.certificates || []).filter(c => !c.archived_at).length ? (domain.certificates || []).filter(c => !c.archived_at).map(c => {
                        const caName = c.root_ca_name || c.issuer || 'Unknown';
                        const caColor = getIssuerColor(caName);
                        return `
                        <div class="cert-item" style="border-left: 5px solid ${caColor};">
                            <div onclick="this.nextElementSibling.classList.toggle('active')" style="cursor:pointer; display:flex; justify-content:space-between; align-items: center;">
                                <div>
                                    <strong style="background: ${caColor}; color: white; padding: 2px 6px; border-radius: 4px; font-size: 0.8rem;">${c.status === 'issued' ? 'CERT' : 'CSR'}</strong> 
                                    <small style="margin-left: 10px; color: #666;">
                                        ${c.valid_from && c.expiry_fmt ? `${c.valid_from} to ${c.expiry_fmt}` : new Date(c.created_at).toLocaleDateString()}
                                    </small>
                                </div>
                                <div style="display:flex; align-items:center; gap:8px;">
                                    ${c.is_ca ? '<span class="tag" style="background:#34495e; color:white; font-size:0.6rem;">CA</span>' : ''}
                                    <span style="font-size: 0.8rem; color: #888;">&blacktriangledown;</span>
                                </div>
                            </div>
                            <div class="collapsible">
                                <p>Status: <span class="tag">${c.status}</span> ${c.request_type === 'acme' ? `<span class="tag" style="background:#0284c7; color:white; font-size:0.75rem; margin-left:4px;">ACME (${(c.acme_type || 'dv').toUpperCase()})</span>` : ''}</p>
                                <p>Authority: <span style="background: ${caColor}; color: white; padding: 2px 6px; border-radius: 4px; font-size: 0.75rem; font-weight: 600;">${caName}</span></p>
                                ${c.chain_incomplete ? `
                                    <div style="background: #fff3cd; color: #856404; border: 1px solid #ffeeba; padding: 8px; border-radius: 4px; font-size: 0.8rem; margin: 10px 0; display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            ⚠️ <strong>Incomplete Chain:</strong> Root CA or intermediate is missing from Authorities.
                                        </div>
                                        <button class="btn btn-sm" style="background: #f39c12; color: white;" onclick="fixChain(${c.id}, ${domain.id})">Fix Chain</button>
                                    </div>
                                ` : ''}
                                <p>Issuer: ${c.issuer || 'N/A'}</p>
                                <p>Import Date: ${new Date(c.created_at).toLocaleString()}</p>
                                <div class="actions" style="margin-top:10px">
                                    <button class="btn btn-sm btn-primary" onclick="showCertificateDetails(${c.id})">Details</button>
                                    ${c.csr ? `
                                        <button class="btn btn-primary btn-sm" onclick="showCsr('${btoa(c.csr)}')">Show CSR</button>
                                        <a href="/certificates/${c.id}/download/csr" class="btn btn-sm">Download CSR</a>
                                    ` : ''}
                                    ${c.status === 'requested' && c.csr ? `
                                        <button class="btn btn-sm" onclick="showFulfillmentOptions(${c.id}, ${domain.id})">Fulfill Certificate</button>
                                    ` : ''}
                                    ${c.status === 'pending_verification' ? `
                                        <button class="btn btn-sm" style="background:#27ae60; color:white;" onclick="fulfillAcme(${c.id}, ${domain.id})">Verify & Fulfill ACME (${(c.acme_type || 'dv').toUpperCase()})</button>
                                    ` : ''}
                                    ${c.status === 'issued' && c.request_type === 'acme' ? `
                                        <button class="btn btn-sm" style="background: #6c757d; color: white;" onclick="switchToManual(${c.id}, ${domain.id})" title="Disable ACME auto-renewal for this certificate">Disable Auto-Renewal</button>
                                    ` : ''}
                                    ${c.certificate ? `
                                        <a href="/certificates/${c.id}/download/cert" class="btn btn-sm">Download Cert</a>
                                        <a href="/certificates/${c.id}/download/chain" class="btn btn-sm" style="background: #27ae60; color: white;">Download Chain</a>
                                        ${c.has_private_key ? `
                                            ${c.has_pfx_password ? 
                                                `<button class="btn btn-sm" onclick="downloadPfx(${c.id})">Download PFX</button>
                                                 <button class="btn btn-sm" onclick="downloadLegacyPfx(${c.id})" style="background:#e67e22; color:white;">Legacy PFX</button>` : 
                                                `<button class="btn btn-sm" onclick="promptPfx(${c.id})">Generate PFX</button>`
                                            }
                                            <button class="btn btn-sm" onclick="downloadKey(${c.id})">Download Key</button>
                                        ` : ''}
                                    ` : `
                                        <button class="btn btn-sm" onclick="uploadCert(${c.id})">Upload Cert</button>
                                        <button class="btn btn-sm" style="background: #e74c3c; color: white;" onclick="deleteCsr(${c.id}, ${domain.id})">Delete CSR</button>
                                    `}
                                </div>
                            </div>
                        </div>
                        `;
                    }).join('') : '<p>No history available</p>'}
                </div>

                ${(domain.certificates || []).filter(c => c.archived_at).length ? `
                <div style="margin-top: 20px;">
                    <div onclick="this.nextElementSibling.classList.toggle('active')" style="cursor:pointer; background: #eee; padding: 10px; border-radius: 4px; display: flex; justify-content: space-between; align-items: center;">
                        <h4 style="margin:0;">Archived Certificates (${(domain.certificates || []).filter(c => c.archived_at).length})</h4>
                        <span>&blacktriangledown;</span>
                    </div>
                    <div class="collapsible" style="padding-top: 10px;">
                        ${(domain.certificates || []).filter(c => c.archived_at).map(c => {
                            const caName = c.root_ca_name || c.issuer || 'Unknown';
                            const caColor = getIssuerColor(caName);
                            return `
                            <div class="cert-item" style="border-left: 5px solid #ccc; opacity: 0.7; margin-bottom: 5px; background: #fdfdfd;">
                                <div onclick="this.nextElementSibling.classList.toggle('active')" style="cursor:pointer; display:flex; justify-content:space-between; align-items: center;">
                                    <div>
                                        <strong style="background: #ccc; color: white; padding: 2px 6px; border-radius: 4px; font-size: 0.8rem;">ARCHIVED</strong> 
                                        <small style="margin-left: 10px; color: #666;">
                                            ${c.expiry_fmt ? `Expired: ${c.expiry_fmt}` : new Date(c.created_at).toLocaleDateString()}
                                        </small>
                                    </div>
                                    <span style="font-size: 0.8rem; color: #888;">&blacktriangledown;</span>
                                </div>
                                <div class="collapsible">
                                    <p>Authority: <span style="background: ${caColor}; color: white; padding: 2px 6px; border-radius: 4px; font-size: 0.75rem; font-weight: 600;">${caName}</span></p>
                                    <p>Issuer: ${c.issuer || 'N/A'}</p>
                                    <p>Archived At: ${new Date(c.archived_at).toLocaleString()}</p>
                                    <div class="actions" style="margin-top:10px">
                                        <button class="btn btn-sm" onclick="showCertificateDetails(${c.id})">Details</button>
                                        <a href="/certificates/${c.id}/download/cert" class="btn btn-sm">Download Cert</a>
                                    </div>
                                </div>
                            </div>
                            `;
                        }).join('')}
                    </div>
                </div>
                ` : ''}

                ${isAdmin ? `
                <hr style="margin-top: 40px; border: 0; border-top: 1px solid #ffcfcf;">
                <div style="text-align: center; padding-bottom: 50px;">
                    <button class="btn btn-sm" style="background: #c0392b; color: white;" onclick="deleteDomain(${domain.id})">Delete Domain & Purge Files</button>
                </div>
                ` : ''}
            `;
            drawerContent.innerHTML = html;

            // Delegated click handler for toggle buttons
            document.querySelectorAll('.group-toggle-btn').forEach(btn => {
                btn.onclick = () => {
                    const dn = btn.getAttribute('data-dn');
                    const domainId = btn.getAttribute('data-domain-id');
                    const current = JSON.parse(btn.getAttribute('data-current'));
                    toggleDomainGroup(dn, domainId, current);
                };
            });

            // Event listeners for radio buttons
            document.querySelectorAll('input[name="csr_option"]').forEach(radio => {
                radio.addEventListener('change', function() {
                    document.getElementById('custom-csr-options').style.display = (this.value === 'custom') ? 'block' : 'none';
                    document.getElementById('upload-csr-options').style.display = (this.value === 'upload') ? 'block' : 'none';
                });
            });
        }

        function toggleDomainStatus(domainId) {
            fetch(`/domains/${domainId}/toggle-status`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                const status = data.is_enabled ? 'enabled' : 'disabled';
                // Update global state and re-render
                openDrawer(domainId);
            });
        }

        function toggleDnsMonitoring(domainId) {
            fetch(`/domains/${domainId}/toggle-dns-monitoring`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    openDrawer(domainId);
                } else {
                    alert(data.message);
                }
            });
        }

        function toggleCertMonitoring(domainId) {
            fetch(`/domains/${domainId}/toggle-cert-monitoring`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    openDrawer(domainId);
                } else {
                    alert(data.message);
                }
            });
        }

        function refreshDomainDns(domainId) {
            const btn = event.target;
            const originalText = btn.innerText;
            btn.innerText = 'Checking...';
            btn.disabled = true;

            fetch(`/dns-health/${domainId}/check`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    // Refresh logs if we are on a page that shows them, 
                    // or just re-open drawer to show updated 'last_dns_check' if we added it there
                    openDrawer(domainId);
                } else {
                    alert(data.message);
                }
            })
            .finally(() => {
                btn.innerText = originalText;
                btn.disabled = false;
            });
        }

        function refreshDomainCertHealth(domainId) {
            const btn = event.target;
            const originalText = btn.innerText;
            btn.innerText = 'Checking...';
            btn.disabled = true;

            fetch(`/cert-health/${domainId}/check`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    openDrawer(domainId);
                } else {
                    alert(data.message);
                }
            })
            .finally(() => {
                btn.innerText = originalText;
                btn.disabled = false;
            });
        }

        function deleteDomain(domainId) {
            if (!confirm('Are you sure you want to delete this domain? This will permanently PURGE all associated certificate files and records.')) {
                return;
            }

            fetch(`/domains/${domainId}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(() => {
                alert('Domain deleted and files purged.');
                window.location.reload();
            });
        }

        function deleteCsr(certId, domainId) {
            if (!confirm('Are you sure you want to delete this CSR?')) {
                return;
            }

            fetch(`/certificates/${certId}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    openDrawer(domainId);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(err => {
                alert('Error deleting CSR: ' + err.message);
            });
        }

        function saveNotes(domainId) {
            const notes = document.getElementById('domain-notes').value;
            const indicator = document.getElementById('notes-saved-indicator');
            
            fetch(`/domains/${domainId}/notes`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ notes })
            })
            .then(res => res.json())
            .then(() => {
                if (indicator) {
                    indicator.style.display = 'inline';
                    setTimeout(() => {
                        indicator.style.display = 'none';
                    }, 2000);
                }
            });
        }

        function toggleDomainGroup(dn, domainId, currentGroups) {
            let newGroups;
            if (currentGroups.includes(dn)) {
                newGroups = currentGroups.filter(g => g !== dn);
            } else {
                newGroups = [...currentGroups, dn];
            }
            updateDomainGroups(domainId, newGroups);
        }

        function updateDomainGroups(domainId, groups) {
            fetch(`/domains/${domainId}/groups`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ allowed_groups: groups })
            })
            .then(res => res.json())
            .then(() => {
                openDrawer(domainId);
            });
        }


        function showCsr(base64Csr) {
            if (!base64Csr) {
                alert('No CSR available');
                return;
            }
            const csr = atob(base64Csr);
            document.getElementById('csr-text').value = csr;
            document.getElementById('csr-modal').style.display = 'block';
        }

        function copyCsr() {
            const textarea = document.getElementById('csr-text');
            textarea.select();
            document.execCommand('copy');
            alert('CSR copied to clipboard');
        }

        function previewCsr(event, domainId) {
            event.preventDefault();
            const checkedOption = document.querySelector('input[name="csr_option"]:checked');
            if (!checkedOption) {
                alert('Please select a CSR option.');
                return;
            }
            const csrOption = checkedOption.value;
            
            if (csrOption === 'upload') {
                initiateCertificateRequest(event, domainId);
                return;
            }

            let query = `?csr_option=${csrOption}`;
            if (csrOption === 'custom') {
                const cn = document.getElementById('csr-cn').value;
                const sans = document.getElementById('csr-sans').value.split(',').map(s => s.trim()).filter(s => s.length > 0);
                query += `&cn=${encodeURIComponent(cn)}`;
                sans.forEach(s => query += `&sans[]=${encodeURIComponent(s)}`);
            }

            console.log(`Fetching CSR preview: /domains/${domainId}/preview-csr-config${query}`);

            fetch(`/domains/${domainId}/preview-csr-config${query}`)
                .then(res => {
                    if (!res.ok) {
                        return res.json().then(err => { throw new Error(err.message || 'Server error'); });
                    }
                    return res.json();
                })
                .then(data => {
                    console.log('CSR Preview data received:', data);
                    const modal = document.getElementById('csr-config-modal');
                    const textArea = document.getElementById('csr-config-text');
                    
                    if (!modal || !textArea) {
                        throw new Error('CSR Modal elements not found in DOM');
                    }

                    textArea.value = data.config;
                    modal.style.display = 'block';
                    overlay.classList.add('active');
                    
                    document.getElementById('csr-config-generate').onclick = () => {
                        const editedConfig = textArea.value;
                        modal.style.display = 'none';
                        initiateCertificateRequest(null, domainId, editedConfig);
                    };
                })
                .catch(err => {
                    console.error('CSR Preview Error:', err);
                    alert('Error preparing CSR preview: ' + err.message);
                });
        }

        function initiateCertificateRequest(event, domainId, manualConfig = null) {
            if (event) event.preventDefault();
            
            let csrData = {};
            if (manualConfig) {
                csrData = {
                    csr_option: 'manual_config',
                    config: manualConfig
                };
            } else {
                const csrOption = document.querySelector('input[name="csr_option"]:checked').value;
                if (csrOption === 'custom') {
                    csrData = {
                        csr_option: 'custom',
                        cn: document.getElementById('csr-cn').value,
                        sans: document.getElementById('csr-sans').value.split(',').map(s => s.trim()).filter(s => s.length > 0)
                    };
                } else if (csrOption === 'upload') {
                    csrData = {
                        csr_option: 'upload',
                        csr: document.getElementById('uploaded-csr').value
                    };
                } else { // auto
                    csrData = { csr_option: 'auto' };
                }
            }

            fetch(`/domains/${domainId}/initiate-request`, { 
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify(csrData)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('CSR generated/uploaded successfully.');
                    openDrawer(domainId); 
                } else {
                    alert('CSR Request Failed: ' + data.message);
                }
            });
        }

        async function textPrompt(title, isSingleLine = false) {
            return new Promise((resolve) => {
                const modal = document.getElementById('text-prompt-modal');
                const textarea = document.getElementById('text-prompt-modal-input');
                const input = document.getElementById('text-prompt-modal-input-single');
                const submit = document.getElementById('text-prompt-modal-submit');
                const cancel = document.getElementById('text-prompt-modal-cancel');
                const titleEl = document.getElementById('text-prompt-modal-title');

                titleEl.innerText = title;
                textarea.value = '';
                input.value = '';
                
                if (isSingleLine) {
                    textarea.style.display = 'none';
                    input.style.display = 'block';
                    setTimeout(() => input.focus(), 10);
                } else {
                    textarea.style.display = 'block';
                    input.style.display = 'none';
                    setTimeout(() => textarea.focus(), 10);
                }

                modal.style.display = 'block';
                overlay.classList.add('active');

                const cleanup = () => {
                    modal.style.display = 'none';
                    if (!drawer.classList.contains('open')) overlay.classList.remove('active');
                    submit.onclick = null;
                    cancel.onclick = null;
                    input.onkeydown = null;
                };

                submit.onclick = () => {
                    const val = isSingleLine ? input.value : textarea.value;
                    cleanup();
                    resolve(val);
                };

                cancel.onclick = () => {
                    cleanup();
                    resolve(null);
                };

                input.onkeydown = (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        submit.click();
                    }
                    if (e.key === 'Escape') cancel.click();
                };
            });
        }

        async function fetchCertStatus(certId) {
            try {
                const res = await fetch(`/certificates/${certId}`);
                const data = await res.json();
                if (data.success && data.certificate) {
                    return { ok: true, status: data.certificate.status, cert: data.certificate };
                }
            } catch (e) {}
            return { ok: false, status: null };
        }

        async function fulfillAcme(certificateId, domainId) {
            console.log('fulfillAcme triggered for ID:', certificateId);
            const modal = document.getElementById('acme-processing-modal');
            const modalTitle = document.getElementById('acme-modal-title');
            const statusText = document.getElementById('acme-status');
            const spinner = document.getElementById('acme-spinner');
            const subtext = document.getElementById('acme-subtext');
            const errorActions = document.getElementById('acme-error-actions');
            const recheckBtn = document.getElementById('acme-recheck-btn');
            
            modal.style.display = 'block';
            overlay.classList.add('active');

            // Reset modal state
            if (modalTitle) modalTitle.innerText = 'Processing ACME Request';
            statusText.innerText = 'Initializing ACME verification...';
            statusText.style.color = 'inherit';
            statusText.style.background = 'transparent';
            statusText.style.border = 'none';
            statusText.style.padding = '0';
            statusText.style.textAlign = 'center';
            spinner.style.display = 'block';
            subtext.style.display = 'block';
            errorActions.style.display = 'none';
            if (recheckBtn) recheckBtn.style.display = 'none';

            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 300000); // 5 minute timeout

            let responseOk = false;
            let responseStatus = 0;
            let data = null;
            let fetchFailed = false;
            let failureError = null;

            try {
                const res = await fetch(`/certificates/${certificateId}/acme-fulfill`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    signal: controller.signal
                });
                clearTimeout(timeoutId);
                responseOk = res.ok;
                responseStatus = res.status;
                const text = await res.text();
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    // Non-JSON response (e.g. 504 Gateway Timeout, Cloudflare 524, or server HTML error)
                    data = {
                        success: false,
                        is_non_json: true,
                        message: `Server returned HTTP ${res.status}: ${res.statusText || 'Gateway Timeout or unexpected response'}`
                    };
                }
            } catch (err) {
                clearTimeout(timeoutId);
                fetchFailed = true;
                failureError = err;
            }

            if (!fetchFailed && data && data.success) {
                modal.style.display = 'none';
                alert('Success! Certificate has been issued via ACME service.');
                openDrawer(domainId);
                return;
            }

            // Failure or timeout occurred. Detect if it was a timeout or server drop.
            const isClientTimeout = fetchFailed && failureError && failureError.name === 'AbortError';
            const isServerTimeout = [504, 524, 408, 502].includes(responseStatus) || (data && data.is_non_json);
            const isTimeoutMsg = (data?.message || failureError?.message || '').toLowerCase().includes('time');
            const isLikelyTimeout = isClientTimeout || isServerTimeout || isTimeoutMsg;

            // Check if certificate was issued in the background despite the connection drop
            statusText.innerText = 'Checking certificate status...';
            statusText.style.color = '#6b7280';

            let check = await fetchCertStatus(certificateId);

            // If not issued yet and it was a timeout, wait 3 seconds and check once more in case DB write was finishing
            if (!check.ok || check.status !== 'issued') {
                if (isLikelyTimeout) {
                    await new Promise(resolve => setTimeout(resolve, 3000));
                    check = await fetchCertStatus(certificateId);
                }
            }

            spinner.style.display = 'none';
            subtext.style.display = 'none';
            errorActions.style.display = 'block';

            if (check.ok && check.status === 'issued') {
                if (modalTitle) modalTitle.innerText = 'Certificate Issued';
                statusText.style.color = '#15803d';
                statusText.style.background = '#f0fdf4';
                statusText.style.border = '1px solid #bbf7d0';
                statusText.style.padding = '14px 18px';
                statusText.style.borderRadius = '6px';
                statusText.style.textAlign = 'left';
                statusText.innerHTML = `<strong>Timed Out, but certificate was issued!</strong><br><span style="font-size:0.85rem; color:#166534; display:block; margin-top:4px;">The connection timed out waiting for the server, but the ACME service completed successfully in the background and the certificate is saved.</span>`;
                openDrawer(domainId);
            } else if (isLikelyTimeout) {
                if (modalTitle) modalTitle.innerText = 'Request Timed Out';
                statusText.style.color = '#b45309';
                statusText.style.background = '#fffbeb';
                statusText.style.border = '1px solid #fde68a';
                statusText.style.padding = '14px 18px';
                statusText.style.borderRadius = '6px';
                statusText.style.textAlign = 'left';
                statusText.innerHTML = `<strong>Request Timed Out</strong><br><span style="font-size:0.85rem; color:#92400e; display:block; margin-top:4px;">The request timed out waiting for the ACME verification, and no certificate has been received yet. Background issuance may still be completing.</span>`;
                
                if (recheckBtn) {
                    recheckBtn.style.display = 'inline-block';
                    recheckBtn.onclick = async () => {
                        recheckBtn.disabled = true;
                        recheckBtn.innerText = 'Checking...';
                        const recheck = await fetchCertStatus(certificateId);
                        recheckBtn.disabled = false;
                        recheckBtn.innerText = 'Check Status Again';
                        if (recheck.ok && recheck.status === 'issued') {
                            if (modalTitle) modalTitle.innerText = 'Certificate Issued';
                            statusText.style.color = '#15803d';
                            statusText.style.background = '#f0fdf4';
                            statusText.style.border = '1px solid #bbf7d0';
                            statusText.innerHTML = `<strong>Certificate is ready!</strong><br><span style="font-size:0.85rem; color:#166534; display:block; margin-top:4px;">The certificate was successfully verified and issued.</span>`;
                            recheckBtn.style.display = 'none';
                            openDrawer(domainId);
                        } else {
                            alert('Certificate status is currently: ' + (recheck.status || 'unknown') + '. It has not been issued yet.');
                        }
                    };
                }
            } else {
                if (modalTitle) modalTitle.innerText = 'ACME Request Failed';
                let msg = data?.message || failureError?.message || 'Unknown error occurred.';
                msg = msg.replace(/^(ACME Error:\s*)+/i, '');

                statusText.innerText = msg;
                statusText.style.color = '#991b1b';
                statusText.style.background = '#fef2f2';
                statusText.style.border = '1px solid #fecaca';
                statusText.style.padding = '14px 18px';
                statusText.style.borderRadius = '6px';
                statusText.style.textAlign = 'left';
                statusText.style.maxHeight = '280px';
                statusText.style.overflowY = 'auto';
            }
        }

        function initiateAcmeRequest(certificateId, domainId, acmeType = 'dv') {
            fetch(`/certificates/${certificateId}/acme-request`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ acme_type: acmeType })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    openDrawer(domainId);
                } else {
                    alert('Error: ' + data.message);
                }
            });
        }

        function showFulfillmentOptions(certificateId, domainId) {
            const modal = document.getElementById('fulfillment-modal');
            modal.style.display = 'block';
            overlay.classList.add('active');

            document.getElementById('fulfill-adcs').onclick = () => {
                modal.style.display = 'none';
                promptAdcsCredentials(certificateId, domainId);
            };

            document.getElementById('fulfill-acme-dv').onclick = () => {
                modal.style.display = 'none';
                initiateAcmeRequest(certificateId, domainId, 'dv');
            };

            document.getElementById('fulfill-acme-ov').onclick = () => {
                modal.style.display = 'none';
                initiateAcmeRequest(certificateId, domainId, 'ov');
            };

            document.getElementById('fulfill-manual').onclick = () => {
                modal.style.display = 'none';
                uploadCert(certificateId, domainId);
            };
        }

        async function promptAdcsCredentials(certificateId, domainId) {
            const adcsUsername = await textPrompt("Enter ADCS Username:", true);
            if (!adcsUsername) return;
            const adcsPassword = await passwordPrompt("Enter ADCS Password:");
            if (!adcsPassword) return;

            fetch(`/certificates/${certificateId}/adcs-request`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ adcs_username: adcsUsername, adcs_password: adcsPassword })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    openDrawer(domainId);
                } else {
                    alert('ADCS Request Failed: ' + data.message);
                }
            })
            .catch(err => {
                alert('Error sending request to ADCS: ' + err.message);
            });
        }

        async function uploadCert(certId, domainId) {
            const certData = await textPrompt("Paste Certificate PEM here:");
            if (certData) {
                fetch(`/certificates/${certId}/upload`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ certificate: certData })
                })
                .then(res => res.json())
                .then(data => {
                    alert('Certificate uploaded');
                    openDrawer(domainId);
                });
            }
        }

        function switchToManual(certId, domainId) {
            if (!confirm('Are you sure you want to disable ACME auto-renewal for this certificate? This will switch the request type to "Manual". Monitoring will still continue, but no new ACME orders will be triggered automatically.')) {
                return;
            }

            fetch(`/certificates/${certId}/switch-to-manual`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    openDrawer(domainId);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(err => {
                alert('Error switching to manual: ' + err.message);
            });
        }

        function fixChain(certId, domainId) {
            fetch(`/certificates/${certId}/fix-chain`, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    openDrawer(domainId);
                } else {
                    alert(data.message);
                }
            });
        }

        function showNotification(message, type = 'error', duration = 6000) {
            let container = document.getElementById('toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toast-container';
                container.style.cssText = 'position: fixed; top: 20px; right: 20px; z-index: 9999; display: flex; flex-direction: column; gap: 10px; max-width: 420px; pointer-events: none;';
                document.body.appendChild(container);
            }

            const toast = document.createElement('div');
            const isError = type === 'error';
            const isSuccess = type === 'success';

            const bg = isError ? '#f8d7da' : (isSuccess ? '#d4edda' : '#fff3cd');
            const color = isError ? '#721c24' : (isSuccess ? '#155724' : '#856404');
            const border = isError ? '#f5c6cb' : (isSuccess ? '#c3e6cb' : '#ffeeba');
            const borderAccent = isError ? '#dc3545' : (isSuccess ? '#28a745' : '#ffc107');

            toast.style.cssText = `
                pointer-events: auto;
                background: ${bg};
                color: ${color};
                border: 1px solid ${border};
                border-left: 5px solid ${borderAccent};
                padding: 12px 16px;
                border-radius: 6px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                font-size: 0.9rem;
                font-family: inherit;
                transition: opacity 0.3s ease, transform 0.3s ease;
                opacity: 0;
                transform: translateY(-10px);
            `;

            const contentDiv = document.createElement('div');
            contentDiv.style.cssText = 'display: flex; align-items: center; gap: 8px; flex: 1;';

            const iconSpan = document.createElement('span');
            iconSpan.innerHTML = isError ? '&#9888;' : (isSuccess ? '&#10003;' : '&#8505;');
            iconSpan.style.cssText = 'font-weight: bold; font-size: 1.1rem; flex-shrink: 0;';

            const textSpan = document.createElement('span');
            textSpan.innerText = message;
            textSpan.style.wordBreak = 'break-word';

            contentDiv.appendChild(iconSpan);
            contentDiv.appendChild(textSpan);
            toast.appendChild(contentDiv);

            const closeBtn = document.createElement('button');
            closeBtn.innerHTML = '&times;';
            closeBtn.setAttribute('aria-label', 'Close');
            closeBtn.style.cssText = 'background: none; border: none; font-size: 1.25rem; line-height: 1; cursor: pointer; color: inherit; padding: 0 0 0 8px; opacity: 0.7; flex-shrink: 0;';
            closeBtn.onmouseover = () => { closeBtn.style.opacity = '1'; };
            closeBtn.onmouseout = () => { closeBtn.style.opacity = '0.7'; };
            closeBtn.onclick = () => {
                toast.style.opacity = '0';
                toast.style.transform = 'translateY(-10px)';
                setTimeout(() => toast.remove(), 300);
            };
            toast.appendChild(closeBtn);

            container.appendChild(toast);

            requestAnimationFrame(() => {
                toast.style.opacity = '1';
                toast.style.transform = 'translateY(0)';
            });

            if (duration > 0) {
                setTimeout(() => {
                    if (toast.parentElement) {
                        toast.style.opacity = '0';
                        toast.style.transform = 'translateY(-10px)';
                        setTimeout(() => toast.remove(), 300);
                    }
                }, duration);
            }
        }

        function passwordPrompt(title, error = null) {
            return new Promise((resolve) => {
                const modal = document.getElementById('password-modal');
                const input = document.getElementById('password-modal-input');
                const submit = document.getElementById('password-modal-submit');
                const cancel = document.getElementById('password-modal-cancel');
                const titleEl = document.getElementById('password-modal-title');
                const errorEl = document.getElementById('password-modal-error');

                if (errorEl) {
                    if (error) {
                        errorEl.innerText = error;
                        errorEl.style.display = 'block';
                    } else {
                        errorEl.style.display = 'none';
                        errorEl.innerText = '';
                    }
                }

                titleEl.innerText = title;
                input.value = '';
                modal.style.display = 'block';
                overlay.classList.add('active');
                input.focus();

                const cleanup = () => {
                    modal.style.display = 'none';
                    if (errorEl) {
                        errorEl.style.display = 'none';
                        errorEl.innerText = '';
                    }
                    if (!drawer.classList.contains('open')) {
                        overlay.classList.remove('active');
                    }
                    submit.onclick = null;
                    cancel.onclick = null;
                    input.onkeydown = null;
                };

                submit.onclick = () => {
                    const val = input.value;
                    cleanup();
                    resolve(val);
                };

                cancel.onclick = () => {
                    cleanup();
                    resolve(null);
                };

                input.onkeydown = (e) => {
                    if (e.key === 'Enter') submit.click();
                    if (e.key === 'Escape') cancel.click();
                };
            });
        }

        async function promptPfx(certId) {
            let error = null;
            while (true) {
                const pwd = await passwordPrompt("Enter PFX Password for generation:", error);
                if (pwd === null) break;
                if (!pwd) {
                    error = "Password is required.";
                    continue;
                }
                const result = await downloadViaPost(`/certificates/${certId}/pfx`, { password: pwd }, true);
                if (result.success) {
                    setTimeout(() => {
                        const domainId = document.querySelector('#drawer h2').getAttribute('data-id');
                        openDrawer(domainId);
                    }, 1000);
                    break;
                } else {
                    error = result.error || 'Failed to generate PFX.';
                }
            }
        }

        async function downloadPfx(certId) {
            let error = null;
            while (true) {
                const pwd = await passwordPrompt("Enter PFX Password to verify and download:", error);
                if (pwd === null) break;
                if (!pwd) {
                    error = "Password is required.";
                    continue;
                }
                const result = await downloadViaPost(`/certificates/${certId}/pfx`, { password: pwd }, true);
                if (result.success) {
                    break;
                } else {
                    error = result.error || 'Invalid PFX password.';
                }
            }
        }

        async function downloadLegacyPfx(certId) {
            if (!confirm("Are you sure you want to generate a legacy PFX? This uses old encryption algorithms (3DES/SHA1) and should only be used for old applications.")) {
                return;
            }
            let error = null;
            while (true) {
                const pwd = await passwordPrompt("Enter PFX Password to verify and download legacy PFX:", error);
                if (pwd === null) break;
                if (!pwd) {
                    error = "Password is required.";
                    continue;
                }
                const result = await downloadViaPost(`/certificates/${certId}/legacy-pfx`, { password: pwd }, true);
                if (result.success) {
                    break;
                } else {
                    error = result.error || 'Invalid PFX password.';
                }
            }
        }

        async function downloadKey(certId) {
            let error = null;
            while (true) {
                const pwd = await passwordPrompt("Enter PFX Password to verify and download private key:", error);
                if (pwd === null) break;
                if (!pwd) {
                    error = "Password is required.";
                    continue;
                }
                const result = await downloadViaPost(`/certificates/${certId}/download/key`, { password: pwd }, true);
                if (result.success) {
                    break;
                } else {
                    error = result.error || 'Invalid PFX password.';
                }
            }
        }

        async function downloadViaPost(url, data, suppressToast = false) {
            try {
                const formData = new FormData();
                formData.append('_token', '{{ csrf_token() }}');
                for (const key in data) {
                    formData.append(key, data[key]);
                }

                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: formData
                });

                const contentType = response.headers.get('content-type') || '';

                if (!response.ok || contentType.includes('application/json')) {
                    let errorMsg = 'Download failed.';
                    if (contentType.includes('application/json')) {
                        try {
                            const jsonData = await response.json();
                            errorMsg = jsonData.error || jsonData.message || errorMsg;
                        } catch (e) {
                            errorMsg = (await response.text()) || errorMsg;
                        }
                    } else {
                        const text = await response.text();
                        if (text) errorMsg = text;
                    }
                    if (!suppressToast) {
                        showNotification(errorMsg, 'error');
                    }
                    return { success: false, error: errorMsg };
                }

                const blob = await response.blob();
                let filename = 'download';
                const disposition = response.headers.get('content-disposition');
                if (disposition) {
                    const filenameRegex = /filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/;
                    const matches = filenameRegex.exec(disposition);
                    if (matches != null && matches[1]) {
                        filename = matches[1].replace(/['"]/g, '').trim();
                    }
                }
                if (!filename || filename === 'download') {
                    if (url.includes('/legacy-pfx')) {
                        filename = 'certificate-legacy.pfx';
                    } else if (url.includes('/pfx')) {
                        filename = 'certificate.pfx';
                    } else if (url.includes('/key')) {
                        filename = 'certificate.key';
                    }
                }

                const blobUrl = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.style.display = 'none';
                a.href = blobUrl;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                setTimeout(() => {
                    window.URL.revokeObjectURL(blobUrl);
                    document.body.removeChild(a);
                }, 1000);

                return { success: true };
            } catch (err) {
                const errorMsg = err.message || 'An unexpected error occurred during download.';
                if (!suppressToast) {
                    showNotification(errorMsg, 'error');
                }
                return { success: false, error: errorMsg };
            }
        }

        function showCertificateDetails(certId) {
            fetch(`/certificates/${certId}`)
                .then(res => res.json())
                .then(data => {
                    if (!data.success) {
                        alert('Error: ' + data.message);
                        return;
                    }

                    const cert = data.certificate;
                    const isCsr = cert.type === 'CSR';

                    let html = `
                        <div style="font-family: monospace; font-size: 0.9rem;">
                            <p><strong>Common Name:</strong> ${cert.common_name}</p>
                            <p><strong>Status:</strong> <span class="tag">${cert.status}</span></p>
                            ${(cert.request_type === 'acme' || cert.acme_type) ? `
                                <p><strong>Validation Type:</strong> <span class="tag" style="background:#0284c7; color:white;">${(cert.acme_type || cert.effective_acme_type || 'dv').toUpperCase() === 'OV' ? 'Organization Validation (OV)' : 'Domain Validation (DV)'}</span></p>
                            ` : ''}
                    `;

                    if (isCsr) {
                        if (cert.sans && cert.sans.length > 0) {
                            html += `<p><strong>Subject Alternative Names (SANs):</strong><br>
                                <span style="display:inline-block; margin-top:5px; padding-left:10px; color:#555;">
                                    ${cert.sans.map(san => `• ${san}`).join('<br>')}
                                </span></p>`;
                        } else {
                            html += `<p><strong>Subject Alternative Names (SANs):</strong> None</p>`;
                        }
                        html += `
                            <hr>
                            <p><strong>Certificate Signing Request (PEM):</strong></p>
                            <textarea readonly style="width: 100%; height: 150px; font-size: 0.8rem; padding: 10px; background: #f8f9fa; border: 1px solid #ddd;">${cert.csr_body || 'N/A'}</textarea>
                        `;
                    } else {
                        html += `
                            <p><strong>Issuer:</strong> ${cert.issuer || 'N/A'}</p>
                            <p><strong>Valid From:</strong> ${cert.valid_from || 'N/A'}</p>
                            <p><strong>Expiry Date:</strong> ${cert.expiry_date || 'N/A'}</p>
                            <p><strong>Serial Number:</strong> ${cert.serial_number || 'N/A'}</p>
                            <p><strong>SHA1 Thumbprint:</strong> ${cert.thumbprint_sha1 || 'N/A'}</p>
                            <p><strong>SHA256 Thumbprint:</strong> ${cert.thumbprint_sha256 || 'N/A'}</p>
                            <p><strong>Is CA:</strong> ${cert.is_ca ? 'Yes' : 'No'}</p>
                        `;
                        if (cert.sans && cert.sans.length > 0) {
                            html += `<p><strong>Subject Alternative Names (SANs):</strong><br>
                                <span style="display:inline-block; margin-top:5px; padding-left:10px; color:#555;">
                                    ${cert.sans.map(san => `• ${san}`).join('<br>')}
                                </span></p>`;
                        } else {
                            html += `<p><strong>Subject Alternative Names (SANs):</strong> None</p>`;
                        }
                        html += `
                            <hr>
                            <p><strong>Public Key (PEM):</strong></p>
                            <textarea readonly style="width: 100%; height: 150px; font-size: 0.8rem; padding: 10px; background: #f8f9fa; border: 1px solid #ddd;">${cert.certificate || 'N/A'}</textarea>
                        `;
                    }

                    html += `</div>`;

                    document.getElementById('details-content').innerHTML = html;
                    document.getElementById('details-modal').style.display = 'block';
                    overlay.classList.add('active');
                    
                    // If we have a specific certificate to highlight in the history list, try to expand it
                    const certItemHeader = document.querySelector(`[onclick*="showCertificateDetails(${certId})"]`);
                    if (certItemHeader) {
                        const historyItem = certItemHeader.closest('.cert-item');
                        if (historyItem) {
                            const collapsible = historyItem.querySelector('.collapsible');
                            if (collapsible) collapsible.classList.add('active');
                            historyItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    }
                })
                .catch(err => {
                    alert('Error loading certificate details: ' + err.message);
                });
        }

        function openEntraDrawer(appId) {
            fetch(`/entra/${appId}`)
                .then(res => res.json())
                .then(data => {
                    renderEntraDrawer(data.app);
                    drawer.classList.add('open');
                    overlay.classList.add('active');
                });
        }

        function renderEntraDrawer(app) {
            const content = document.getElementById('drawer-content');
            let html = `
                <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                    <h2 data-id="${app.id}" data-type="entra">${app.display_name}</h2>
                    <button class="btn" onclick="closeDrawer()" style="background:none; border:none; font-size:1.5rem; cursor:pointer;">&times;</button>
                </div>
                <p style="color:#666; margin-top:-10px;">Application ID: ${app.app_id}</p>
                <p style="color:#888; font-size:0.9rem; margin-top:-5px;">Object ID: ${app.object_id} | Type: ${(app.type || '').replaceAll('_', ' ')}</p>

                <div style="margin-top:20px;">
                    <h3>Secrets & Certificates</h3>
                    <table style="width:100%; border-collapse: collapse; margin-top:10px;">
                        <thead>
                            <tr style="text-align:left; border-bottom:1px solid #eee;">
                                <th style="padding:10px 5px;">Type</th>
                                <th style="padding:10px 5px;">Name/Hint</th>
                                <th style="padding:10px 5px;">Expires</th>
                            </tr>
                        </thead>
                        <tbody>
            `;

            app.secrets.sort((a, b) => new Date(b.end_date) - new Date(a.end_date));

            app.secrets.forEach(secret => {
                const days = Math.ceil((new Date(secret.end_date) - new Date()) / (1000 * 60 * 60 * 24));
                const isExpired = days <= 0;
                let color = '#2ecc71';
                if (isExpired) color = '#e74c3c';
                else if (days <= 10) color = '#c0392b';
                else if (days <= 30) color = '#f1c40f';

                html += `
                    <tr style="border-bottom:1px solid #f9f9f9; ${isExpired ? 'opacity: 0.5;' : ''}">
                        <td style="padding:10px 5px;"><span class="tag ${secret.type === 'secret' ? 'client' : 'server'}">${secret.type.replaceAll('_', ' ')}</span></td>
                        <td style="padding:10px 5px;">
                            ${secret.display_name || 'No name'}<br>
                            <small style="color:#888;">${secret.hint ? 'Hint: ' + secret.hint : (secret.thumbprint ? 'Thumb: ' + secret.thumbprint.substring(0,8) : '')}</small>
                        </td>
                        <td style="padding:10px 5px; color:${color}; font-weight:bold;">${new Date(secret.end_date).toLocaleDateString()}</td>
                    </tr>
                `;
            });

            if (app.secrets.length === 0) {
                html += `<tr><td colspan="3" style="padding:20px; text-align:center; color:#888;">No secrets or certificates found.</td></tr>`;
            }

            html += `
                        </tbody>
                    </table>
                </div>

                <div style="margin-top:30px;">
                    <h3>Notes</h3>
                    <textarea id="entra-notes" style="width:100%; height:100px; padding:10px; border:1px solid #ddd; border-radius:4px; margin-top:5px;">${app.notes || ''}</textarea>
                    <button class="btn btn-primary" onclick="updateEntraNotes(${app.id})" style="margin-top:5px;">Save Notes</button>
                </div>

                <div style="margin-top:30px;">
                    <h3>Tags</h3>
                    <div id="entra-tags-list" style="margin-bottom:10px;">
                        ${app.tags.map(tag => `
                            <span class="tag ${tag.type}" style="padding:5px 10px; margin-right:5px; position:relative; padding-right:25px;">
                                ${tag.name}
                                <span onclick="removeEntraTag(${tag.id}, ${app.id})" style="position:absolute; right:5px; cursor:pointer; color:#e74c3c;">&times;</span>
                            </span>
                        `).join('')}
                    </div>
                    <div style="display:flex; gap:5px;">
                        <input type="text" id="new-entra-tag-name" placeholder="New tag..." style="flex:1; padding:5px;">
                        <select id="new-entra-tag-type" style="padding:5px;">
                            <option value="server">Blue</option>
                            <option value="client">Green</option>
                        </select>
                        <button class="btn" onclick="addEntraTag(${app.id})">Add</button>
                    </div>
                </div>
            `;

            content.innerHTML = html;
        }

        function updateEntraNotes(appId) {
            const notes = document.getElementById('entra-notes').value;
            fetch(`/entra/${appId}/notes`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ notes })
            }).then(() => alert('Notes saved'));
        }

        function addEntraTag(appId) {
            const name = document.getElementById('new-entra-tag-name').value;
            const type = document.getElementById('new-entra-tag-type').value;
            if (!name) return;

            fetch(`/entra/${appId}/tags`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ name, type })
            }).then(res => res.json()).then(tag => {
                openEntraDrawer(appId);
            });
        }

        function removeEntraTag(tagId, appId) {
            fetch(`/tags/${tagId}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            }).then(() => openEntraDrawer(appId));
        }

    </script>

    @auth
    <script>
        (function() {
            const sessionLifetimeMs = {{ (int) config('session.lifetime', 30) }} * 60 * 1000;
            const loginUrl = "{{ route('login') }}?expired=1";
            const STORAGE_KEY = 'certdrawer_last_activity';

            function updateActivity() {
                localStorage.setItem(STORAGE_KEY, Date.now().toString());
            }

            function checkSessionTimeout() {
                const storedTime = localStorage.getItem(STORAGE_KEY);
                if (!storedTime) {
                    return;
                }

                const lastActivity = parseInt(storedTime, 10);
                const elapsed = Date.now() - lastActivity;

                if (elapsed >= sessionLifetimeMs) {
                    localStorage.removeItem(STORAGE_KEY);
                    window.location.href = loginUrl;
                }
            }

            // Record initial activity
            updateActivity();

            // Throttle activity event listeners so we do not spam localStorage on rapid interactions
            let throttleTimer = null;
            ['mousedown', 'keydown', 'scroll', 'touchstart'].forEach(function(evt) {
                window.addEventListener(evt, function() {
                    if (!throttleTimer) {
                        updateActivity();
                        throttleTimer = setTimeout(function() {
                            throttleTimer = null;
                        }, 5000);
                    }
                }, { passive: true });
            });

            // Periodically check timeout every 10 seconds
            setInterval(checkSessionTimeout, 10000);

            // Immediate checks when user returns to this tab or tab gains focus
            document.addEventListener('visibilitychange', function() {
                if (document.visibilityState === 'visible') {
                    checkSessionTimeout();
                }
            });
            window.addEventListener('focus', function() {
                checkSessionTimeout();
            });

            // React if another tab logged out or cleared the session activity
            window.addEventListener('storage', function(e) {
                if (e.key === STORAGE_KEY && !e.newValue) {
                    checkSessionTimeout();
                }
            });
        })();
    </script>
    @endauth
</body>
</html>
