function showToast(message, type = 'success', duration = 3000) {
    const toast = document.createElement('div');
    toast.className = `toast align-items-center text-white bg-${type} border-0 position-fixed bottom-0 end-0 m-3`;
    toast.style.cssText = 'z-index:9999; min-width:300px;';
    toast.setAttribute('role', 'alert');
    const escHtml = (s) => { const d = document.createElement('div'); d.appendChild(document.createTextNode(s)); return d.innerHTML; };
    toast.innerHTML = `<div class="d-flex"><div class="toast-body">${escHtml(message)}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div>`;
    document.body.appendChild(toast);
    const bsToast = new bootstrap.Toast(toast, {delay: duration});
    bsToast.show();
    toast.addEventListener('hidden.bs.toast', () => toast.remove());
}
