// data-model-picker on a text input turns it into a dropdown of the models its provider offers.
// data-provider-field names the provider <select> in the same form, data-url holds the list route
// with __P__ for the provider. The submitted name stays on whichever control is active.
const lists = new Map();

function fetchModels(urlTemplate, provider) {
    const url = urlTemplate.replace('__P__', encodeURIComponent(provider));
    if (!lists.has(url)) {
        lists.set(url, fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => (r.ok ? r.json() : null))
            .catch(() => null));
    }
    return lists.get(url);
}

function setup(input) {
    const form = input.form;
    const providerSelect = form?.elements[input.dataset.providerField];
    if (!providerSelect) {
        return;
    }
    const name = input.name;
    const required = input.required;
    const select = document.createElement('select');
    select.className = input.className;
    select.hidden = true;
    select.dataset.modelSelect = '';
    const note = document.createElement('span');
    note.className = 'block text-xs text-gray-500 dark:text-gray-400';
    note.dataset.modelNote = '';
    input.after(select);
    select.after(note);
    let version = 0;

    const showInput = (message = '') => {
        select.hidden = true;
        select.removeAttribute('name');
        select.required = false;
        input.hidden = false;
        input.name = name;
        input.required = required;
        note.textContent = message;
    };

    const showSelect = (models) => {
        const current = input.value;
        select.replaceChildren();
        const add = (value, label) => {
            const o = document.createElement('option');
            o.value = value;
            o.textContent = label;
            select.append(o);
        };
        if (current !== '' && !models.includes(current)) {
            add(current, `${current} (${input.dataset.notListed})`);
        }
        models.forEach((m) => add(m, m));
        add('', input.dataset.other);
        select.value = current !== '' ? current : models[0] ?? '';
        select.options[select.selectedIndex].defaultSelected = true;
        input.hidden = true;
        input.removeAttribute('name');
        input.required = false;
        select.hidden = false;
        select.name = name;
        select.required = required;
        note.textContent = '';
        sync();
    };

    function sync() {
        if (select.hidden) {
            return;
        }
        if (select.value === '') {
            input.hidden = false;
            input.name = name;
            input.required = required;
            select.removeAttribute('name');
            select.required = false;
            input.focus();
        } else {
            input.value = select.value;
        }
    }

    const load = async () => {
        const provider = providerSelect.value;
        const mine = ++version;
        if (provider === 'none') {
            showInput();
            input.disabled = true;
            return;
        }
        input.disabled = false;
        note.textContent = input.dataset.loading;
        const body = await fetchModels(input.dataset.url, provider);
        if (mine !== version) {
            return;
        }
        if (body && Array.isArray(body.models) && body.models.length) {
            showSelect(body.models);
        } else {
            showInput(body?.error || input.dataset.failed);
        }
    };

    select.addEventListener('change', () => {
        if (select.value === '') {
            input.value = '';
        }
        sync();
    });
    providerSelect.addEventListener('change', () => {
        input.value = '';
        load();
    });
    load();
}

export function initModelPickers() {
    document.querySelectorAll('input[data-model-picker]').forEach(setup);
}
