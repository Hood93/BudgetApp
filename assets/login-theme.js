(function () {
    let choice = 'auto';
    try { choice = localStorage.getItem('budgetapp-theme') || 'auto'; } catch (_) {}
    if (choice === 'light' || choice === 'dark') document.documentElement.dataset.theme = choice;
    const button = document.getElementById('toggle-password');
    const password = document.getElementById('password');
    if (button && password) {
        button.hidden = false;
        button.addEventListener('click', function () {
            const visible = password.type === 'password';
            password.type = visible ? 'text' : 'password';
            button.textContent = visible ? 'Nascondi' : 'Mostra';
            button.setAttribute('aria-pressed', String(visible));
        });
    }
})();
