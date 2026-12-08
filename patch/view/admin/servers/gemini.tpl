<div class="card card-shadow shadow-lg rounded mb-3" id="geminiSettings"
     data-off="{$translate->get('GeminiOff')|escape:'html'}"
     data-active="{$translate->get('GeminiActive')|escape:'html'}"
     data-pending="{$translate->get('GeminiPending')|escape:'html'}"
     data-upgrade="{$translate->get('GeminiUpgrade')|escape:'html'}"
     data-offline="{$translate->get('GeminiOffline')|escape:'html'}"
     data-error="{$translate->get('GeminiError')|escape:'html'}">
    <div class="card-header"><h4>Gemini &amp; Antigravity</h4></div>
    <div class="card-body">
        <p class="text-muted">{$translate->get('GeminiNote')}</p>
        <div class="text-danger" role="alert" data-gemini-error></div>
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th scope="col">{$translate->get('GeminiServer')}</th><th scope="col">Gemini</th><th scope="col">{$translate->get('GeminiState')}</th></tr></thead>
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
                const name = server.name + ' #' + server.id;
                row.insertCell().textContent = name;
                const box = document.createElement('input');
                box.type = 'checkbox';
                box.checked = server.enabled;
                box.dataset.node = server.id;
                box.setAttribute('aria-label', 'Gemini — ' + name);
                row.insertCell().append(box);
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
        const box = event.target;
        if (!box.matches('[data-node]')) return;
        if (saving) {
            box.checked = !box.checked;
            return;
        }
        saving = true;
        revision += 1;
        box.disabled = true;
        let saved = false;
        alert.textContent = '';
        try {
            const body = new FormData();
            body.append('token', token);
            body.append('id', box.dataset.node);
            body.append('enabled', box.checked ? '1' : '0');
            await request('save', {method: 'POST', body: body});
            saved = true;
            box.closest('tr').lastElementChild.textContent = card.dataset.pending;
            snapshot = '';
        } catch (error) {
            box.checked = !box.checked;
            alert.textContent = card.dataset.error;
        } finally {
            saving = false;
            box.disabled = false;
        }
        if (saved) await load();
    });

    load();
    setInterval(function () { if (!document.hidden) load(); }, 10000);
})();
</script>
{/literal}
