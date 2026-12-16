(function () {
  const pageTitleElement = document.getElementById('pageTitleLabel');
  if (!pageTitleElement) return;

  const originalTitleSuffix = document.title.includes('|')
    ? document.title.slice(document.title.indexOf('|') + 1).trim()
    : '';
  const activeClasses = ['bg-gradient-to-r', 'from-emerald-500', 'to-teal-400', 'text-slate-950', 'font-bold', 'shadow-lg'];
  let latestRequest = 0;
  let pageIntervals = [];

  function isAjaxRoute(url) {
    return url.origin === window.location.origin && /\.php$/i.test(url.pathname);
  }

  function isDownloadRoute(url, formData) {
    const downloadParams = ['download_csv', 'download_table', 'download_database', 'export'];
    if (downloadParams.some(param => url.searchParams.has(param))) return true;
    if (formData && downloadParams.some(param => formData.has(param))) return true;
    const action = formData && formData.get('action');
    return action === 'download_database';
  }

  function addSubmitterData(formData, submitter) {
    if (submitter && submitter.name && !submitter.disabled) {
      formData.append(submitter.name, submitter.value);
    }
  }

  function getPageExports(source) {
    const names = new Set();
    const functionPattern = /\b(?:async\s+)?function\s+([A-Za-z_$][\w$]*)\s*\(/g;
    let match;
    while ((match = functionPattern.exec(source)) !== null) names.add(match[1]);
    return Array.from(names);
  }

  function executePageScripts(page) {
    const scripts = Array.from(page.querySelectorAll('script'));
    for (const script of scripts) {
      const type = (script.getAttribute('type') || '').toLowerCase();
      if (type && type !== 'text/javascript' && type !== 'application/javascript') continue;
      if (script.src) {
        throw new Error('Page content cannot load additional external scripts through AJAX.');
      }

      const source = script.textContent;
      script.remove();
      if (!source.trim()) continue;

      const names = getPageExports(source);
      const exportsSource = names.map(name =>
        `${JSON.stringify(name)}: (typeof ${name} === 'undefined' ? undefined : ${name})`
      ).join(',');
      const exports = new Function(`${source}\nreturn {${exportsSource}};`)();
      names.forEach(name => {
        if (typeof exports[name] !== 'undefined') window[name] = exports[name];
      });
    }
  }

  function updateNavigation(page, url) {
    const currentPage = page.dataset.currentPage || new URL(url).pathname.split('/').pop();
    const currentPath = new URL(url).pathname;
    const sidebarLinks = document.querySelectorAll('#sidebar nav a[href]');
    sidebarLinks.forEach(link => {
      const linkUrl = new URL(link.href, window.location.href);
      const isCurrent = linkUrl.pathname === currentPath;
      link.classList.remove(...activeClasses);
      link.classList.add('text-slate-300', 'hover:bg-white/10', 'hover:text-white');
      if (isCurrent) {
        link.classList.remove('text-slate-300', 'hover:bg-white/10', 'hover:text-white');
        const selectedClasses = link.classList.contains('text-xs')
          ? ['bg-gradient-to-r', 'from-emerald-500', 'to-teal-400', 'text-white', 'font-bold', 'shadow']
          : activeClasses;
        link.classList.add(...selectedClasses);
        link.setAttribute('aria-current', 'page');
      } else {
        link.removeAttribute('aria-current');
      }
    });

    const mobileLinks = document.querySelectorAll('.mobile-navigation a[href]');
    mobileLinks.forEach(link => {
      const isCurrent = new URL(link.href, window.location.href).pathname === currentPath;
      link.classList.toggle('is-current', isCurrent);
      if (isCurrent) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
    const moreButton = document.getElementById('mobileMoreButton');
    const morePages = ['restock.php', 'low_stock.php', 'sales.php', 'customers.php', 'purchases.php', 'reports.php', 'backup.php', 'settings.php'];
    if (moreButton) {
      const moreIsCurrent = morePages.includes(currentPage);
      moreButton.classList.toggle('is-current', moreIsCurrent);
      moreButton.setAttribute('aria-expanded', 'false');
      const moreMenu = document.getElementById('mobileMoreMenu');
      if (moreMenu) {
        moreMenu.classList.add('hidden');
        moreMenu.classList.remove('is-open');
      }
    }
    const quickSearch = document.getElementById('quickPageSearch');
    const quickResults = document.getElementById('quickPageResults');
    const userMenu = document.getElementById('userMenu');
    const userMenuButton = document.getElementById('userMenuButton');
    const userMenuIcon = document.getElementById('userMenuIcon');
    if (userMenu) userMenu.classList.add('hidden');
    if (userMenuButton) userMenuButton.setAttribute('aria-expanded', 'false');
    if (userMenuIcon) userMenuIcon.classList.remove('rotate-180');
    if (quickSearch) {
      quickSearch.value = '';
      quickSearch.blur();
    }
    if (quickResults) quickResults.classList.add('hidden');
  }

  function showFlash(page) {
    const flash = page.querySelector('[data-ajax-flash]');
    if (!flash) return;
    if (window.Swal) {
      window.Swal.fire({
        toast: true,
        position: 'top-end',
        icon: flash.dataset.icon || 'info',
        title: flash.dataset.message || '',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true
      });
    }
    flash.remove();
  }

  function showRequestError(message) {
    if (window.Swal) {
      window.Swal.fire({ icon: 'error', title: 'Request Failed', text: message });
    } else {
      window.alert(message);
    }
  }

  async function navigate(url, options) {
    const settings = options || {};
    const target = new URL(url, window.location.href);
    if (!isAjaxRoute(target)) {
      window.location.assign(target.href);
      return;
    }

    const requestId = ++latestRequest;
    const method = settings.method || 'GET';
    let responseReceived = false;
    let responseUrl = target.href;
    const requestOptions = {
      method,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'text/html'
      },
      credentials: 'same-origin'
    };
    if (method !== 'GET' && settings.body) requestOptions.body = settings.body;
    document.body.setAttribute('aria-busy', 'true');

    try {
      const response = await fetch(target.href, requestOptions);
      responseReceived = true;
      responseUrl = response.url || target.href;
      const responseHtml = await response.text();
      if (requestId !== latestRequest) return;

      const nextDocument = new DOMParser().parseFromString(responseHtml, 'text/html');
      const nextPage = nextDocument.getElementById('pageContent');
      if (!nextPage) {
        window.location.assign(response.url || target.href);
        return;
      }

      const pageTitle = nextPage.dataset.pageTitle || 'Dashboard';
      const pharmacyName = nextPage.dataset.pharmacyName || originalTitleSuffix;
      const nextUrl = new URL(responseUrl);
      if (target.hash && !nextUrl.hash) nextUrl.hash = target.hash;
      const currentPage = document.getElementById('pageContent');
      if (window.Chart && typeof window.Chart.getChart === 'function') {
        currentPage.querySelectorAll('canvas').forEach(canvas => {
          const chart = window.Chart.getChart(canvas);
          if (chart) chart.destroy();
        });
      }
      currentPage.replaceWith(nextPage);

      pageIntervals.forEach(window.clearInterval);
      pageIntervals = [];
      const originalSetInterval = window.setInterval;
      window.setInterval = function () {
        const intervalId = originalSetInterval.apply(window, arguments);
        pageIntervals.push(intervalId);
        return intervalId;
      };
      try {
        executePageScripts(nextPage);
      } finally {
        window.setInterval = originalSetInterval;
      }

      pageTitleElement.textContent = pageTitle;
      document.title = pharmacyName ? `${pageTitle} | ${pharmacyName}` : pageTitle;
      const footerName = document.getElementById('pharmacyFooterName');
      if (footerName) footerName.textContent = `${pharmacyName}.`;
      const udharBadge = document.getElementById('udharCustomerBadge');
      if (udharBadge) {
        const badgeCount = Number(nextPage.dataset.udharCustomerBadge) || 0;
        udharBadge.textContent = String(badgeCount);
        udharBadge.classList.toggle('hidden', badgeCount === 0);
      }
      updateNavigation(nextPage, nextUrl);

      if (settings.pushHistory !== false) {
        window.history.pushState({ zaAjax: true }, '', nextUrl.href);
      } else {
        window.history.replaceState({ zaAjax: true }, '', nextUrl.href);
      }
      showFlash(nextPage);
      window.dispatchEvent(new CustomEvent('za:page-loaded', { detail: { url: nextUrl.href } }));

      if (nextUrl.hash) {
        const hashTarget = document.getElementById(decodeURIComponent(nextUrl.hash.slice(1)));
        if (hashTarget) hashTarget.scrollIntoView();
      } else {
        window.scrollTo(0, 0);
      }
      if (!response.ok) showRequestError(`The server returned status ${response.status}.`);
    } catch (error) {
      if (error.name === 'AbortError') return;
      console.error('AJAX page request failed:', error);
      if (responseReceived) {
        window.location.assign(responseUrl);
      } else if (method === 'GET' && settings.allowFallback !== false) {
        window.location.assign(target.href);
      } else {
        showRequestError('The request could not be completed. Please check your connection and try again.');
      }
    } finally {
      if (requestId === latestRequest) document.body.removeAttribute('aria-busy');
    }
  }

  window.zaNavigate = function (url) {
    navigate(url, { method: 'GET' });
  };
  window.history.replaceState({ zaAjax: true }, '', window.location.href);

  document.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[href]');
    if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self') || link.hasAttribute('data-no-ajax')) return;

    const target = new URL(link.href, window.location.href);
    if (!isAjaxRoute(target) || isDownloadRoute(target) || target.protocol !== 'http:' && target.protocol !== 'https:') return;
    if (target.pathname === window.location.pathname && target.search === window.location.search && target.hash) {
      const hashTarget = document.getElementById(decodeURIComponent(target.hash.slice(1)));
      if (hashTarget) {
        event.preventDefault();
        window.history.pushState({ zaAjax: true }, '', target.href);
        hashTarget.scrollIntoView();
      }
      return;
    }

    event.preventDefault();
    navigate(target.href, { method: 'GET' });
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.hasAttribute('data-no-ajax')) return;
    if (form.target && form.target !== '_self') return;

    const submitter = event.submitter || null;
    const action = submitter && submitter.formAction ? submitter.formAction : form.action;
    const method = (submitter && submitter.formMethod ? submitter.formMethod : form.method || 'GET').toUpperCase();
    const formData = new FormData(form);
    addSubmitterData(formData, submitter);
    const target = new URL(action || window.location.href, window.location.href);
    if (!isAjaxRoute(target) || isDownloadRoute(target, formData) || !['GET', 'POST'].includes(method)) return;

    event.preventDefault();
    if (method === 'GET') {
      const params = new URLSearchParams(target.search);
      formData.forEach((value, key) => {
        if (typeof value === 'string') params.append(key, value);
      });
      target.search = params.toString();
      navigate(target.href, { method: 'GET' });
    } else {
      navigate(target.href, { method: 'POST', body: formData, allowFallback: false });
    }
  });

  window.addEventListener('popstate', () => {
    navigate(window.location.href, { method: 'GET', pushHistory: false });
  });
})();
