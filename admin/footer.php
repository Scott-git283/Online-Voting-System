            </div> <!-- End Container Fluid -->
        </div> <!-- End Page Content Wrapper -->
    </div> <!-- End Wrapper -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Initialize Bootstrap Tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })

        // Sidebar Toggle Logic
        const sidebarToggle = document.body.querySelector('#sidebarToggle');
        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', event => {
                event.preventDefault();
                document.body.classList.toggle('sb-sidenav-toggled');
                localStorage.setItem('sb|sidebar-toggle', document.body.classList.contains('sb-sidenav-toggled'));
            });
        }
        
        // Restore Sidebar State
        if (localStorage.getItem('sb|sidebar-toggle') === 'true') {
            document.body.classList.add('sb-sidenav-toggled');
        }

        // Dark Mode Toggle Logic
        const themeToggleBtn = document.getElementById('theme-toggle');
        const themeIcon = themeToggleBtn ? themeToggleBtn.querySelector('i') : null;
        const htmlElement = document.documentElement;

        // Load saved theme
        const savedTheme = localStorage.getItem('theme');
        if (savedTheme) {
            htmlElement.setAttribute('data-theme', savedTheme);
            if (savedTheme === 'dark' && themeIcon) {
                themeIcon.classList.replace('fa-moon', 'fa-sun');
            }
        }

        if (themeToggleBtn) {
            themeToggleBtn.addEventListener('click', () => {
                const currentTheme = htmlElement.getAttribute('data-theme');
                const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
                htmlElement.setAttribute('data-theme', newTheme);
                localStorage.setItem('theme', newTheme);
                if (themeIcon) {
                    themeIcon.classList.toggle('fa-moon');
                    themeIcon.classList.toggle('fa-sun');
                }
            });
        }

        // Fullscreen Toggle Logic
        const fullscreenToggleBtn = document.getElementById('fullscreen-toggle');
        const fullscreenIcon = fullscreenToggleBtn ? fullscreenToggleBtn.querySelector('i') : null;

        if (fullscreenToggleBtn) {
            fullscreenToggleBtn.addEventListener('click', () => {
                if (!document.fullscreenElement) {
                    document.documentElement.requestFullscreen().catch((err) => {
                        console.log(`Error attempting to enable fullscreen: ${err.message}`);
                    });
                } else {
                    if (document.exitFullscreen) {
                        document.exitFullscreen();
                    }
                }
            });
        }
    </script>
    <style>
        /* Sidebar Item Animation on page load */
        @keyframes sidebarItemFadeIn {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
    </style>
    <script>
        // Staggered Sidebar Animation on page load
        document.addEventListener('DOMContentLoaded', () => {
            const sidebarElements = document.querySelectorAll('#sidebar-wrapper .sidebar-heading, #sidebar-wrapper .list-group > *');
            sidebarElements.forEach((el, index) => {
                el.style.animation = `sidebarItemFadeIn 0.4s ease-out forwards ${index * 50}ms`;
            });

            // Animate charts on scroll
            if (typeof window.chartsToAnimate !== 'undefined' && window.chartsToAnimate.length > 0) {
                const chartObserver = new IntersectionObserver((entries, observer) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            const chartConfig = window.chartsToAnimate.find(c => c.elementId === entry.target.id);
                            if (chartConfig && !entry.target.dataset.initialized) {
                                chartConfig.init();
                                entry.target.dataset.initialized = 'true'; // Mark as initialized
                                observer.unobserve(entry.target);
                            }
                        }
                    });
                }, { threshold: 0.25 }); // Start animation when 25% of the chart is visible

                window.chartsToAnimate.forEach(c => {
                    const el = document.getElementById(c.elementId);
                    if (el) chartObserver.observe(el);
                });
            }
        });
    </script>
</body>
</html>