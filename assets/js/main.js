/**
 * DRIVEZY - Shared Frontend Utilities (Toast, Modal, FAQ, Mobile Nav)
 */

window.showToast = function (message, type = 'info') {
  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    container.className = 'toast-container';
    document.body.appendChild(container);
  }
  const toast = document.createElement('div');
  toast.className = `toast toast-${type}`;
  toast.textContent = message;
  container.appendChild(toast);
  setTimeout(() => {
    toast.style.opacity = '0';
    toast.style.transition = 'opacity 0.25s ease';
    setTimeout(() => toast.remove(), 260);
  }, 4000);
};

window.toggleMobileNav = function () {
  const links = document.getElementById('nav-links');
  const actions = document.getElementById('nav-actions');
  if (links) links.classList.toggle('open');
  if (actions) actions.classList.toggle('open');
};

document.addEventListener('DOMContentLoaded', () => {
  // FAQ Accordion
  document.querySelectorAll('.faq-q').forEach((btn) => {
    btn.addEventListener('click', () => {
      const item = btn.closest('.faq-item');
      if (item) item.classList.toggle('open');
    });
  });

  // Flash toast from PHP session
  const flashEl = document.getElementById('php-flash-toast');
  if (flashEl) {
    const msg = flashEl.dataset.message;
    const type = flashEl.dataset.type || 'info';
    if (msg) window.showToast(msg, type);
  }
});
