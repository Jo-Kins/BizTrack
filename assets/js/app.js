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

    // -------------------------------
    // Sidebar controls
    // -------------------------------

    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarBackdrop = document.getElementById('sidebarBackdrop');
    const sidebar = document.getElementById('mainSidebar');

    function hasSidebarClass() {
        return document.body.className
            .split(/\s+/)
            .includes('sidebar-open');
    }

    function setSidebarClass(open) {
        let classes = document.body.className
            .split(/\s+/)
            .filter(Boolean);

        classes = classes.filter(name => name !== 'sidebar-open');

        if (open) {
            classes.push('sidebar-open');
        }

        document.body.className = classes.join(' ');
    }

    function openSidebar() {
        if (!sidebarToggle || !sidebar) return;

        setSidebarClass(true);
        sidebarToggle.setAttribute('aria-expanded', 'true');
        sidebarToggle.setAttribute('aria-label', 'Close navigation');
        sidebar.setAttribute('aria-hidden', 'false');
    }

    function closeSidebar() {
        if (!sidebarToggle || !sidebar) return;

        setSidebarClass(false);
        sidebarToggle.setAttribute('aria-expanded', 'false');
        sidebarToggle.setAttribute('aria-label', 'Open navigation');
        sidebar.setAttribute('aria-hidden', 'true');
    }

    if (sidebarToggle && sidebarBackdrop && sidebar) {
        sidebarToggle.addEventListener('click', function () {
            if (hasSidebarClass()) {
                closeSidebar();
            } else {
                openSidebar();
            }
        });

        sidebarBackdrop.addEventListener('click', closeSidebar);

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });
    }

    // Theme management
    // -------------------------------

    function applyTheme(theme) {
        const selectedTheme = theme === 'dark' ? 'dark' : 'light';
        document.body.dataset.theme = selectedTheme;
    }

    function initializeTheme() {
        const pageTheme = contentArea.dataset.theme;
        const bodyTheme = document.body.dataset.theme;

        applyTheme(pageTheme || bodyTheme || 'light');
    }

    // -------------------------------
    // Image previews
    // -------------------------------

    function initializeImagePreviews() {
        const imageInputs = contentArea.querySelectorAll(
            'input[type="file"][accept*="image"]'
        );

        imageInputs.forEach(input => {
            if (input.dataset.previewInitialized === 'true') {
                return;
            }

            input.dataset.previewInitialized = 'true';

            input.addEventListener('change', function () {
                let preview = input.parentElement.querySelector(
                    '[data-upload-preview]'
                );

                if (!preview) {
                    preview = document.createElement('img');
                    preview.dataset.uploadPreview = 'true';
                    preview.alt = 'Selected image preview';
                    preview.style.width = '120px';
                    preview.style.height = '120px';
                    preview.style.objectFit = 'cover';
                    preview.style.borderRadius = '10px';
                    preview.style.marginTop = '10px';

                    input.insertAdjacentElement('afterend', preview);
                }

                if (input.dataset.previewUrl) {
                    URL.revokeObjectURL(input.dataset.previewUrl);
                    delete input.dataset.previewUrl;
                }

                const file = input.files && input.files[0];

                if (!file) {
                    preview.removeAttribute('src');
                    preview.style.display = 'none';
                    return;
                }

                const allowedTypes = [
                    'image/jpeg',
                    'image/png',
                    'image/webp'
                ];

                if (!allowedTypes.includes(file.type)) {
                    alert('Please select a JPEG, PNG or WebP image.');
                    input.value = '';
                    preview.style.display = 'none';
                    return;
                }

                if (file.size > 3 * 1024 * 1024) {
                    alert('The selected image must not exceed 3 MB.');
                    input.value = '';
                    preview.style.display = 'none';
                    return;
                }

                const previewUrl = URL.createObjectURL(file);

                input.dataset.previewUrl = previewUrl;
                preview.src = previewUrl;
                preview.style.display = 'block';
            });
        });
    }

    // -------------------------------
    // Navigation helpers
    // -------------------------------

    function getPagePath(url) {
        const target = new URL(url, window.location.href);
        return target.pathname.replace(/^\/biztrack\//, '');
    }

    function isAllowedPage(url) {
        return allowedPages.includes(getPagePath(url));
    }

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

    // -------------------------------
    // Reports charts
    // -------------------------------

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

    function destroyReportCharts() {
        if (!window.bizTrackCharts) return;

        Object.values(window.bizTrackCharts).forEach(chart => {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        });

        window.bizTrackCharts = {};
    }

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

            const isDark = document.body.dataset.theme === 'dark';

            const textColor = isDark ? '#e7edf7' : '#263449';
            const mutedColor = isDark ? '#a4b2c5' : '#718096';
            const gridColor = isDark ? '#34445a' : '#e5eaf2';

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
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                labels: {
                                    color: textColor
                                }
                            }
                        },
                        scales: {
                            x: {
                                ticks: {
                                    color: mutedColor
                                },
                                grid: {
                                    color: gridColor
                                }
                            },
                            y: {
                                ticks: {
                                    color: mutedColor
                                },
                                grid: {
                                    color: gridColor
                                }
                            }
                        }
                    }
                });
            });

        } catch (error) {
            console.error('Reports charts could not be loaded:', error);
        }
    }

    // -------------------------------
    // Initialize page features
    // -------------------------------

    async function initializePage() {
        initializeImagePreviews();

        await initializeReports();

        const pdfButton = document.getElementById('downloadReportPdf');

        if (pdfButton && !pdfButton.dataset.initialized) {
            pdfButton.dataset.initialized = 'true';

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

    // -------------------------------
    // SPA page loading
    // -------------------------------

    async function loadPage(url, options = {}) {
        const target = new URL(url, window.location.href);

        if (!isAllowedPage(target.href)) {
            window.location.href = target.href;
            return;
        }

        if (currentRequest) {
            currentRequest.abort();
        }

        const requestController = new AbortController();
        currentRequest = requestController;

        const requestId = (window.bizTrackNavigationId || 0) + 1;
        window.bizTrackNavigationId = requestId;

        const requestOptions = {
            method: options.method || 'GET',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: requestController.signal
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

            if (requestId !== window.bizTrackNavigationId) {
                return;
            }

            const parser = new DOMParser();
            const pageDocument = parser.parseFromString(html, 'text/html');
            const newContent = pageDocument.querySelector('.main-content');

            if (!newContent) {
                window.location.href = response.url || target.href;
                return;
            }

            const newTheme =
                newContent.dataset.theme ||
                pageDocument.body.dataset.theme;

            if (newTheme) {
                applyTheme(newTheme);
            }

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
            if (
                error.name === 'AbortError' ||
                requestId !== window.bizTrackNavigationId
            ) {
                return;
            }

            contentArea.style.opacity = '1';
            console.error(error);
            alert('Page loading failed. Please try again.');

        } finally {
            if (currentRequest === requestController) {
                currentRequest = null;
                contentArea.style.opacity = '1';
            }
        }
    }
    // -------------------------------
    // Sidebar navigation
    // -------------------------------

    document.addEventListener('click', function (event) {
        const link = event.target.closest('.sidebar nav a');

        if (!link) return;

        const target = new URL(link.href, window.location.href);

        if (target.origin !== window.location.origin) return;

        if (!isAllowedPage(target.href)) return;

        event.preventDefault();

        closeSidebar();

        loadPage(target.href);
    });

    // -------------------------------
    // Theme selection
    // -------------------------------

    document.addEventListener('change', function (event) {
        if (event.target.id === 'theme') {
            applyTheme(event.target.value);
        }
    });

    // -------------------------------
    // AJAX form submissions
    // -------------------------------

    document.addEventListener('submit', function (event) {
        const form = event.target.closest('form[data-spa-form]');

        if (!form) return;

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

    // -------------------------------
    // Browser back and forward
    // -------------------------------

    window.addEventListener('popstate', function () {
        loadPage(window.location.href, {
            updateHistory: false
        });
    });

    // -------------------------------
    // Start BizTrack
    // -------------------------------

    initializeTheme();
    initializePage();
});