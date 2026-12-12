const url = document.querySelector('#url');
const key = document.querySelector('#key');
const model = document.querySelector('#model');
const status = document.querySelector('#status');

async function load() {
    const settings = await window.lacakwaskithaSettings.load();

    url.value = settings.openaiUrl ?? '';
    key.value = settings.openaiApiKey ?? '';
    model.value = settings.openaiModel ?? '';
}

document.querySelector('#save').addEventListener('click', async () => {
    await window.lacakwaskithaSettings.save({
        openaiUrl: url.value.trim(),
        openaiApiKey: key.value.trim(),
        openaiModel: model.value.trim(),
    });

    status.textContent = 'Saved. Restart LacakWaskitha to apply.';
    setTimeout(() => window.lacakwaskithaSettings.close(), 800);
});

document
    .querySelector('#cancel')
    .addEventListener('click', () => window.lacakwaskithaSettings.close());

void load();
