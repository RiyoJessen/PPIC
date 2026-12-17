document.addEventListener('DOMContentLoaded', () => {
    // Sidebar toggle
    const menuToggle = document.getElementById('menu-toggle');
    if (menuToggle) {
        menuToggle.addEventListener('click', (e) => {
            e.preventDefault();
            document.getElementById('wrapper').classList.toggle('toggled');
        });
    }

    // Interactive table search
    const searchInputs = document.querySelectorAll('.table-search');
    searchInputs.forEach(input => {
        const targetTable = document.querySelector(input.dataset.target);
        if (!targetTable) return;

        input.addEventListener('keyup', () => {
            const query = input.value.toLowerCase();
            const rows = targetTable.querySelectorAll('tbody tr');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    });

    const searchStateKey = `ppic:search-state:${window.location.pathname}${window.location.search}`;
    const filterAttributes = ['data-product-filter', 'data-master-filter', 'data-variant-filter'];
    const statefulControls = () => Array.from(document.querySelectorAll('input[type="search"], .table-search, select'))
        .filter(control => {
            if (control.closest('form')?.method.toUpperCase() === 'GET') return false;
            if (control.matches('input[type="search"], .table-search')) return true;
            return control.tagName === 'SELECT' && /(?:sort|pagesize)$/i.test(control.id);
        });
    const getControlKey = (control, index) => {
        if (control.id) return `#${control.id}`;
        if (control.name) return `name:${control.name}`;
        if (control.dataset.target) return `target:${control.dataset.target}`;
        return `control:${index}`;
    };
    const saveSearchState = () => {
        const controls = statefulControls();
        const pages = Array.from(document.querySelectorAll('.finish-product-page-number, [id$="PageNumber"]'))
            .map(pageNumber => {
                const match = pageNumber.textContent.trim().match(/^(\d+)\s*\//);
                const pagination = pageNumber.closest('.finish-product-pagination');
                return match && pageNumber.id && pagination
                    ? { id: pageNumber.id, page: Number(match[1]) }
                    : null;
            })
            .filter(Boolean);
        const filters = filterAttributes.flatMap(attribute => {
            const activeButton = document.querySelector(`[${attribute}].is-active`);
            return activeButton ? [{ attribute, value: activeButton.getAttribute(attribute) }] : [];
        });
        if (controls.length === 0 && pages.length === 0 && filters.length === 0 && window.scrollY <= 0) {
            try {
                sessionStorage.removeItem(searchStateKey);
            } catch (_) {}
            return;
        }

        try {
            sessionStorage.setItem(searchStateKey, JSON.stringify({
                controls: controls.map((control, index) => ({
                    key: getControlKey(control, index),
                    value: control.value
                })),
                filters,
                pages,
                scrollY: window.scrollY
            }));
        } catch (error) {
            console.warn('Kondisi pencarian tidak dapat disimpan di sesi browser.', error);
        }
    };

    let scrollSaveTimer = null;
    document.addEventListener('input', saveSearchState);
    document.addEventListener('change', saveSearchState);
    document.addEventListener('click', event => {
        if (event.target.closest('[data-product-filter], [data-master-filter], [data-variant-filter], .finish-product-page-controls button')) {
            saveSearchState();
        }
    });
    window.addEventListener('scroll', () => {
        window.clearTimeout(scrollSaveTimer);
        scrollSaveTimer = window.setTimeout(saveSearchState, 120);
    }, { passive: true });
    window.addEventListener('pagehide', saveSearchState);

    let savedSearchState = null;
    try {
        const storedState = sessionStorage.getItem(searchStateKey);
        savedSearchState = storedState ? JSON.parse(storedState) : null;
    } catch (error) {
        console.warn('Kondisi pencarian tersimpan tidak dapat dibaca.', error);
        sessionStorage.removeItem(searchStateKey);
    }

    if (savedSearchState) {
        const restorePageState = () => {
            const controls = statefulControls();
            controls.forEach((control, index) => {
                const savedControl = savedSearchState.controls?.find(item => item.key === getControlKey(control, index));
                if (!savedControl || control.value === savedControl.value) return;
                control.value = savedControl.value;
                control.dispatchEvent(new Event(control.matches('select') ? 'change' : 'input', { bubbles: true }));
                if (control.classList.contains('table-search')) {
                    control.dispatchEvent(new KeyboardEvent('keyup', { bubbles: true }));
                }
            });

            (savedSearchState.filters || []).forEach(filter => {
                const button = Array.from(document.querySelectorAll(`[${filter.attribute}]`))
                    .find(item => item.getAttribute(filter.attribute) === filter.value);
                if (button && !button.classList.contains('is-active')) button.click();
            });

            (savedSearchState.pages || []).forEach(savedPage => {
                const pageNumber = document.getElementById(savedPage.id);
                const pagination = pageNumber?.closest('.finish-product-pagination');
                const nextButton = pagination?.querySelector('.finish-product-page-controls button:last-child');
                const pageMatch = pageNumber?.textContent.trim().match(/^(\d+)\s*\//);
                let currentPage = pageMatch ? Number(pageMatch[1]) : 1;
                while (nextButton && currentPage < savedPage.page && !nextButton.disabled) {
                    nextButton.click();
                    currentPage++;
                }
            });

            if (Number.isFinite(savedSearchState.scrollY) && savedSearchState.scrollY > 0) {
                const targetY = savedSearchState.scrollY;
                window.scrollTo({ top: targetY, left: 0, behavior: 'instant' });
                document.documentElement.classList.remove('app-restoring-scroll');
                window.requestAnimationFrame(() => {
                    if (Math.abs(window.scrollY - targetY) > 2) {
                        window.scrollTo({ top: targetY, left: 0, behavior: 'instant' });
                    }
                });
            } else {
                document.documentElement.classList.remove('app-restoring-scroll');
            }
        };

        restorePageState();
    } else {
        document.documentElement.classList.remove('app-restoring-scroll');
    }

    // Auto-reset notification badge when bell button is clicked or dropdown is opened
    const notifBellButton = document.getElementById('notifBellButton');
    const notifDropdownContainer = document.getElementById('notifDropdownContainer');
    let notifMarkedRead = false;

    function resetNotificationCounter() {
        const badge = document.getElementById('notifBadgeCounter');
        const hasUnread = !!badge || document.querySelectorAll('.notif-unread-dot').length > 0;
        if (notifMarkedRead || !hasUnread) {
            return;
        }
        notifMarkedRead = true;

        if (badge) {
            badge.style.setProperty('display', 'none', 'important');
        }
        const markReadBtn = document.getElementById('notifMarkReadBtn');
        if (markReadBtn) {
            markReadBtn.style.display = 'none';
        }
        const allReadBadge = document.getElementById('notifAllReadBadge');
        if (allReadBadge) {
            allReadBadge.style.display = 'inline-block';
        }
        document.querySelectorAll('.notif-unread-dot').forEach(el => el.remove());
        document.querySelectorAll('.notif-unread-item').forEach(el => {
            el.classList.remove('bg-primary-subtle', 'bg-opacity-10');
        });

        // Kirim request ke backend dengan keepalive agar tetap selesai walau user langsung pindah halaman/divisi
        fetch('/notifications/mark-read-ajax', {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        }).then(res => {
            if (!res.ok) {
                notifMarkedRead = false;
            }
        }).catch(() => {
            fetch('/notifications/mark-read-ajax', {
                credentials: 'same-origin',
                keepalive: true
            }).catch(() => {
                notifMarkedRead = false;
            });
        });
    }

    if (notifBellButton) {
        notifBellButton.addEventListener('click', resetNotificationCounter);
    }
    if (notifDropdownContainer) {
        notifDropdownContainer.addEventListener('show.bs.dropdown', resetNotificationCounter);
    }

    // Slim top progress bar for standard page navigations (no white flash or stuck state)
    const navProgress = document.getElementById('appNavProgress');
    if (navProgress) {
        let startTimer = null;
        let slowTimer = null;

        const resetProgress = () => {
            if (startTimer) {
                clearTimeout(startTimer);
                startTimer = null;
            }
            if (slowTimer) {
                clearTimeout(slowTimer);
                slowTimer = null;
            }
            navProgress.classList.remove('is-loading', 'is-slow');
        };

        const startProgress = () => {
            resetProgress();
            startTimer = setTimeout(() => {
                navProgress.classList.add('is-loading');
                slowTimer = setTimeout(() => {
                    navProgress.classList.add('is-slow');
                }, 380);
            }, 90);
        };

        document.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            const link = event.target.closest('a[href]');
            if (!link) return;
            if (link.hasAttribute('download') || link.getAttribute('target') === '_blank') return;
            if (link.hasAttribute('data-bs-toggle') || link.hasAttribute('data-ajax-delete') || link.hasAttribute('data-month-pill')) return;
            const rawHref = (link.getAttribute('href') || '').trim();
            if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:')) return;
            try {
                const targetUrl = new URL(link.href, window.location.origin);
                if (targetUrl.origin !== window.location.origin) return;
                if (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search) return;
            } catch (_) {
                return;
            }
            startProgress();
        });

        document.addEventListener('submit', (event) => {
            if (event.defaultPrevented) return;
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (form.getAttribute('target') === '_blank') return;
            startProgress();
        });

        window.addEventListener('pageshow', resetProgress);
    }
});

// Run AI analysis on demand
function runAiAnalysis(materialId, buttonEl) {
    if (!buttonEl) return;
    const originalText = buttonEl.innerHTML;
    buttonEl.disabled = true;
    buttonEl.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menganalisis dengan AI...';

    fetch(`/api/ai/analyze?material_id=${materialId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success && data.analysis) {
                const modal = new bootstrap.Modal(document.getElementById('aiAnalysisModal'));
                document.getElementById('modalMaterialName').textContent = data.analysis.material.name;
                document.getElementById('modalRiskBadge').className = 'badge ' + (data.analysis.material.stock_status === 'Kritis' ? 'bg-danger' : (data.analysis.material.stock_status === 'Waspada' ? 'bg-warning text-dark' : 'bg-success'));
                document.getElementById('modalRiskBadge').textContent = data.analysis.material.stock_status;
                document.getElementById('modalRecommendedQty').textContent = `${data.analysis.final_recommended_qty.toLocaleString('id-ID')} ${data.analysis.material.unit}`;
                document.getElementById('modalAiNarrative').innerHTML = data.analysis.narrative.replace(/\n\n/g, '<br><br>').replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
                document.getElementById('modalAiSource').textContent = data.analysis.source;
                
                modal.show();
            } else {
                alert('Gagal mengambil analisis AI: ' + (data.error || 'Terjadi kesalahan sistem.'));
            }
        })
        .catch(err => {
            console.error(err);
            alert('Koneksi terputus saat menghubungi engine AI.');
        })
        .finally(() => {
            buttonEl.disabled = false;
            buttonEl.innerHTML = originalText;
        });
}
