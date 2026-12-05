(function () {
  const storageKey = 'za-pharmacare-theme';
  const root = document.documentElement;

  function updateCharts(theme) {
    if (!window.Chart || !window.Chart.instances) return;

    const isDark = theme === 'dark';
    Object.values(window.Chart.instances).forEach((chart) => {
      const options = chart.config.options;
      if (!options) return;

      options.color = isDark ? '#e7e0ec' : '#666666';
      options.plugins = options.plugins || {};
      options.plugins.legend = options.plugins.legend || {};
      options.plugins.legend.labels = options.plugins.legend.labels || {};
      options.plugins.legend.labels.color = isDark ? '#e7e0ec' : '#666666';
      Object.values(options.scales || {}).forEach((scale) => {
        scale.ticks = scale.ticks || {};
        scale.ticks.color = isDark ? '#e7e0ec' : '#666666';
        scale.grid = scale.grid || {};
        scale.grid.color = isDark ? '#4a4453' : '#e5e7eb';
      });
      chart.update('none');
    });
  }

  function applyTheme(theme) {
    const isDark = theme === 'dark';
    root.classList.toggle('dark-theme', isDark);
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
      button.setAttribute('aria-label', isDark ? 'Switch to light mode' : 'Switch to dark mode');
      button.setAttribute('title', isDark ? 'Switch to light mode' : 'Switch to dark mode');
      const darkIcon = button.querySelector('[data-theme-icon="dark"]');
      const lightIcon = button.querySelector('[data-theme-icon="light"]');
      if (darkIcon) darkIcon.classList.toggle('hidden', isDark);
      if (lightIcon) lightIcon.classList.toggle('hidden', !isDark);
    });
  }

  let savedTheme = 'light';
  try {
    savedTheme = localStorage.getItem(storageKey) === 'dark' ? 'dark' : 'light';
  } catch (error) {
    savedTheme = 'light';
  }
  applyTheme(savedTheme);

  document.addEventListener('DOMContentLoaded', function () {
    const theme = root.classList.contains('dark-theme') ? 'dark' : 'light';
    applyTheme(theme);
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
      button.addEventListener('click', function () {
        const theme = root.classList.contains('dark-theme') ? 'light' : 'dark';
        applyTheme(theme);
        try {
          localStorage.setItem(storageKey, theme);
        } catch (error) {
          button.setAttribute('title', 'Theme changed for this page only because browser storage is unavailable');
        }
        updateCharts(theme);
      });
    });
    updateCharts(theme);
  });
})();
