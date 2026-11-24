(() => {
  const root = document.documentElement;
  const key = 'bus-theme';

  function restoreTheme() {
    try {
      root.dataset.theme = localStorage.getItem(key) === 'dark' ? 'dark' : 'light';
    } catch {
      root.dataset.theme ||= 'light';
    }
  }

  function updateButton(button) {
    const dark = root.dataset.theme === 'dark';
    button.title = dark ? 'Switch to light mode' : 'Switch to dark mode';
    button.setAttribute('aria-label', button.title);
    button.setAttribute('aria-pressed', String(dark));
  }

  restoreTheme();
  document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('theme-toggle');
    updateButton(button);
    button.addEventListener('click', () => {
      root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
      updateButton(button);
      try {
        localStorage.setItem(key, root.dataset.theme);
      } catch {
        // The current page still supports switching when storage is unavailable.
      }
    });
    window.addEventListener('pageshow', event => {
      if (event.persisted) {
        restoreTheme();
        updateButton(button);
      }
    });
  });
})();
