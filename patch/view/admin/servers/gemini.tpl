<div class="card card-shadow shadow-lg rounded mb-3" id="geminiSettings"
     data-off="{$translate->get('GeminiOff')|escape:'html'}"
     data-active="{$translate->get('GeminiActive')|escape:'html'}"
     data-pending="{$translate->get('GeminiPending')|escape:'html'}"
     data-upgrade="{$translate->get('GeminiUpgrade')|escape:'html'}"
     data-upgrade-vpn="{$translate->get('GeminiUpgradeVpn')|escape:'html'}"
     data-offline="{$translate->get('GeminiOffline')|escape:'html'}"
     data-direct="{$translate->get('GeminiDirect')|escape:'html'}"
     data-exit="{$translate->get('GeminiExit')|escape:'html'}"
     data-error="{$translate->get('GeminiError')|escape:'html'}">
    <div class="card-header"><h4>Gemini &amp; Antigravity</h4></div>
    <div class="card-body">
        <p class="text-muted">{$translate->get('GeminiNote')}</p>
        <div class="text-danger" role="alert" data-gemini-error></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th scope="col">{$translate->get('GeminiServer')}</th><th scope="col">Gemini</th><th scope="col">{$translate->get('GeminiExit')}</th><th scope="col">{$translate->get('GeminiState')}</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
{literal}
<script>
(function () {
    const card = document.getElementById('geminiSettings');
    const rows = card.querySelector('tbody');
    const alert = card.querySelector('[data-gemini-error]');
    const endpoint = '/xmplus-patch.php?do=gemini.';
    let token = '', snapshot = '', saving = false, loading = false, revision = 0;

    async function request(action, options) {
        const response = await fetch(endpoint + action, options);
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(card.dataset.error);
        return data;
    }

    async function load() {
        if (saving || loading) return;
        loading = true;
        const requestRevision = revision;
        try {
            const data = await request('admin', {cache: 'no-store'});
            if (saving || revision !== requestRevision) return;
            token = data.token;
            const next = JSON.stringify(data.servers);
            alert.textContent = '';
            if (snapshot === next) return;
            snapshot = next;
            const elements = data.servers.map(function (server) {
                const row = document.createElement('tr');
                const name = server.label || (server.name + ' #' + server.id);
                row.insertCell().textContent = name;
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.checked = server.enabled;
                row.dataset.node = server.key;
                box.setAttribute('aria-label', 'Gemini â€” ' + name);
                row.insertCell().append(box);
                const exit = document.createElement('select');
                exit.className = 'form-select form-select-sm';
                exit.setAttribute('aria-label', card.dataset.exit + ' â€” ' + name);
                exit.append(new Option(card.dataset.direct, '0'));
                for (const candidate of data.servers) {
                    if (candidate.kind !== 'xray' || candidate.key === server.key) continue;
                    const usable = server.kind === 'xray'
                        ? (candidate.egress || candidate.id === server.target)
                        : (candidate.vpn_egress || candidate.id === server.target);
                    if (!usable) continue;
                    exit.append(new Option(candidate.label || (candidate.name + ' #' + candidate.id), candidate.id));
                }
                exit.value = String(server.target);
                exit.dataset.saved = exit.value;
                exit.disabled = !server.capable;
                if (!server.capable) exit.title = card.dataset.upgrade;
                row.insertCell().append(exit);
                row.insertCell().textContent = card.dataset[server.state];
                return row;
            });
            rows.replaceChildren(...elements);
        } catch (error) {
            alert.textContent = card.dataset.error;
        } finally {
            loading = false;
        }
    }

    rows.addEventListener('change', async function (event) {
        const row = event.target.closest('tr[data-node]');
        if (!row) return;
        const box = row.querySelector('input');
        const exit = row.querySelector('select');
        const changedBox = event.target === box;
        const revert = function () {
            if (changedBox) box.checked = !box.checked;
            else exit.value = exit.dataset.saved;
        };
        if (saving) {
            revert();
            return;
        }
        saving = true;
        revision += 1;
        const exitWasDisabled = exit.disabled;
        box.disabled = true;
        exit.disabled = true;
        let saved = false;
        alert.textContent = '';
        try {
            const body = new FormData();
            body.append('token', token);
            body.append('id', row.dataset.node);
            body.append('enabled', box.checked ? '1' : '0');
            body.append('target', exit.value || '0');
            await request('save', {method: 'POST', body: body});
            saved = true;
            exit.dataset.saved = exit.value;
            row.lastElementChild.textContent = card.dataset.pending;
            snapshot = '';
        } catch (error) {
            revert();
            alert.textContent = card.dataset.error;
        } finally {
            saving = false;
            box.disabled = false;
            exit.disabled = exitWasDisabled;
        }
        if (saved) await load();
    });

    load();
    setInterval(function () { if (!document.hidden) load(); }, 10000);
})();
</script>
{/literal}
