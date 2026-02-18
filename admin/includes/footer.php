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

            // Update icon on fullscreen change
            document.addEventListener('fullscreenchange', () => {
                if (fullscreenIcon) {
                    if (document.fullscreenElement) {
                        fullscreenIcon.classList.replace('fa-expand', 'fa-compress');
                    } else {
                        fullscreenIcon.classList.replace('fa-compress', 'fa-expand');
                    }
                }
            });
        }
    </script>
    <style>
        /* Sidebar Item Animation on page load */
        @keyframes sidebarItemFadeIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        /* Content Animation on page load */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translate3d(0, 20px, 0);
            }
            to {
                opacity: 1;
                transform: translate3d(0, 0, 0);
            }
        }
        .animate-fade-in-up { animation: fadeInUp 0.5s ease-out both; }
        .delay-100 { animation-delay: 0.1s; }
        .delay-200 { animation-delay: 0.2s; }
        .delay-300 { animation-delay: 0.3s; }
        .delay-400 { animation-delay: 0.4s; }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Sidebar Animation
            const sidebarElements = document.querySelectorAll('#sidebar-wrapper .sidebar-heading, #sidebar-wrapper .list-group > *');
            sidebarElements.forEach((el, index) => {
                el.style.animation = `sidebarItemFadeIn 0.4s ease-out forwards ${index * 50}ms`;
            });

            // Animate charts on scroll
            if (typeof window.chartsToAnimate !== 'undefined' && window.chartsToAnimate.length > 0) {
                const observer = new IntersectionObserver((entries, obs) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            const config = window.chartsToAnimate.find(c => c.elementId === entry.target.id);
                            if (config && !entry.target.dataset.initialized) {
                                config.init();
                                entry.target.dataset.initialized = 'true';
                                obs.unobserve(entry.target);
                            }
                        }
                    });
                }, { threshold: 0.25 });
                
                window.chartsToAnimate.forEach(c => {
                    const el = document.getElementById(c.elementId);
                    if (el) observer.observe(el);
                });
            }
        });
    </script>
</body>
</html>