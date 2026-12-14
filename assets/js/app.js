
document.addEventListener('DOMContentLoaded', function () {
    const contentArea = document.querySelector('.main-content');

    if (!contentArea) return;

    const allowedPages = [
        'index.php',
        'pages/income.php',
        'pages/expenses.php',
        'pages/transactions.php',
        'pages/reports.php',
        'pages/settings.php'
    ];

    let currentRequest = null;

    // Convert a URL into a BizTrack page path.
    function getPagePath(url) {
        const target = new URL(url, window.location.href);
        return target.pathname.replace(/^\/biztrack\//, '');
    }

    function isAllowedPage(url) {
        return allowedPages.includes(getPagePath(url));
    }

    // Update the active sidebar link.
    function updateActiveLink(url) {
        const target = new URL(url, window.location.href);

        document.querySelectorAll('.sidebar nav a').forEach(link => {
            link.classList.remove('active');

            const linkUrl = new URL(link.href, window.location.href);

            if (linkUrl.pathname === target.pathname) {
                link.classList.add('active');
            }
        });
    }

    // Load Chart.js only when Reports needs it.
    function loadChartLibrary() {
        return new Promise((resolve, reject) => {
            if (window.Chart) {
                resolve();
                return;
            }

            const existingScript = document.querySelector(
                'script[data-biztrack-chart]'
            );

            if (existingScript) {
                existingScript.addEventListener('load', resolve, { once: true });
                existingScript.addEventListener('error', reject, { once: true });
                return;
            }

            const script = document.createElement('script');

            script.src =
                'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js';

            script.dataset.biztrackChart = 'true';

            script.onload = resolve;
            script.onerror = reject;

            document.head.appendChild(script);
        });
    }

    // Destroy previous charts before creating new ones.
    function destroyReportCharts() {
        if (!window.bizTrackCharts) return;

        Object.values(window.bizTrackCharts).forEach(chart => {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        });

        window.bizTrackCharts = {};
    }

    // Initialize the Reports charts after its content is loaded.
    async function initializeReports() {
        const dataElement = document.getElementById(
            'biztrack-report-chart-data'
        );

        if (!dataElement) return;

        try {
            const chartData = JSON.parse(dataElement.textContent);

            await loadChartLibrary();

            destroyReportCharts();

            const canvases = contentArea.querySelectorAll('canvas');

            window.bizTrackCharts = {};

            const configurations = [
                {
                    key: 'incomeExpense',
                    type: 'bar',
                    labels: chartData.incomeExpenseLabels,
                    datasets: [{
                        label: 'Income and Expenses',
                        data: chartData.incomeExpenseData,
                        backgroundColor: ['#16a36a', '#e05252']
                    }]
                },
                {
                    key: 'category',
                    type: 'doughnut',
                    labels: chartData.categoryLabels,
                    datasets: [{
                        label: 'Expenses by Category',
                        data: chartData.categoryData
                    }]
                },
                {
                    key: 'monthly',
                    type: 'line',
                    labels: chartData.monthlyLabels,
                    datasets: [
                        {
                            label: 'Income',
                            data: chartData.monthlyIncome,
                            borderColor: '#16a36a',
                            tension: 0.3
                        },
                        {
                            label: 'Expenses',
                            data: chartData.monthlyExpenses,
                            borderColor: '#e05252',
                            tension: 0.3
                        }
                    ]
                }
            ];

            canvases.forEach((canvas, index) => {
                const config = configurations[index];

                if (!config || !Array.isArray(config.labels)) return;

                window.bizTrackCharts[config.key] = new Chart(canvas, {
                    type: config.type,
                    data: {
                        labels: config.labels,
                        datasets: config.datasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false
                    }
                });
            });

        } catch (error) {
            console.error('Reports charts could not be loaded:', error);
        }
    }

    // Initialize content-specific features.
    async function initializePage() {
        await initializeReports();

        const pdfButton = document.getElementById('downloadReportPdf');

        if (pdfButton) {
            pdfButton.addEventListener('click', function () {
                Object.values(window.bizTrackCharts || {}).forEach(chart => {
                    if (chart) {
                        chart.resize();
                    }
                });

                window.print();
            });
        }
    }

    // Load a page or submit a form without refreshing the browser.
    async function loadPage(url, options = {}) {
        const target = new URL(url, window.location.href);

        if (!isAllowedPage(target.href)) {
            window.location.href = target.href;
            return;
        }

        if (currentRequest) {
            currentRequest.abort();
        }

        currentRequest = new AbortController();

        const requestOptions = {
            method: options.method || 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: currentRequest.signal
        };

        if (options.body) {
            requestOptions.body = options.body;
        }

        try {
            contentArea.style.opacity = '0.5';

            const response = await fetch(target.href, requestOptions);

            if (!response.ok) {
                throw new Error('Unable to load this page.');
            }

            const html = await response.text();

            const parser = new DOMParser();

            const pageDocument = parser.parseFromString(
                html,
                'text/html'
            );

            const newContent = pageDocument.querySelector('.main-content');

            // A missing main section may mean the login page was returned.
            if (!newContent) {
                window.location.href = response.url || target.href;
                return;
            }

            // Remove old chart instances before replacing content.
            destroyReportCharts();

            contentArea.innerHTML = newContent.innerHTML;

            document.title = pageDocument.title || 'BizTrack';

            if (options.updateHistory !== false) {
                window.history.pushState(
                    { page: target.href },
                    '',
                    target.href
                );
            }

            updateActiveLink(target.href);

            contentArea.style.opacity = '1';

            await initializePage();

        } catch (error) {
            if (error.name === 'AbortError') return;

            contentArea.style.opacity = '1';

            console.error(error);

            alert('Page loading failed. Please try again.');

        } finally {
            currentRequest = null;
        }
    }

    // Sidebar navigation.
    document.addEventListener('click', function (event) {
        const link = event.target.closest('.sidebar nav a');

        if (!link) return;

        const target = new URL(link.href, window.location.href);

        if (target.origin !== window.location.origin) return;

        if (!isAllowedPage(target.href)) return;

        event.preventDefault();

        loadPage(target.href);
    });

    // Handle forms marked for SPA submission.
    document.addEventListener('submit', function (event) {
        const form = event.target.closest('form[data-spa-form]');

        if (!form) return;

        // Respect any existing inline confirmation or validation.
        if (event.defaultPrevented) return;

        event.preventDefault();

        const method = (form.method || 'GET').toUpperCase();

        const action = new URL(
            form.getAttribute('action') || window.location.href,
            window.location.href
        );

        if (action.origin !== window.location.origin) {
            form.submit();
            return;
        }

        if (!isAllowedPage(action.href)) {
            form.submit();
            return;
        }

        const formData = new FormData(form);

        if (method === 'GET') {
            const params = new URLSearchParams();

            for (const [key, value] of formData.entries()) {
                if (typeof value === 'string') {
                    params.append(key, value);
                }
            }

            action.search = params.toString();

            loadPage(action.href);

        } else if (method === 'POST') {
            loadPage(action.href, {
                method: 'POST',
                body: formData
            });

        } else {
            form.submit();
        }
    });

    // Browser back and forward buttons.
    window.addEventListener('popstate', function () {
        loadPage(window.location.href, {
            updateHistory: false
        });
    });

    // Initialize the current page.
    initializePage();
});
