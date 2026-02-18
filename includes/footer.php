    <!-- Content ends here -->
</div>

<?php if (!isset($hide_footer) || !$hide_footer): ?>
<!-- Footer Start -->
<footer class="footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4 col-md-6 text-center text-md-start">
                <h5 class="fw-bold mb-3 text-primary">VoteSecure</h5>
                <p class="text-muted small">Empowering organizations with secure, transparent, and accessible online voting solutions. Your voice matters.</p>
                <div class="d-flex gap-3 mt-3 justify-content-center justify-content-md-start">
                    <a href="#" class="text-muted"><i class="fab fa-twitter"></i></a>
                    <a href="#" class="text-muted"><i class="fab fa-facebook"></i></a>
                    <a href="#" class="text-muted"><i class="fab fa-linkedin"></i></a>
                </div>
            </div>
            <div class="col-lg-2 col-md-6 text-center text-md-start">
                <h6 class="fw-bold mb-3">Quick Links</h6>
                <ul class="list-unstyled text-muted small">
                    <li class="mb-2"><a href="index.php" class="text-decoration-none text-muted">Home</a></li>
                    <li class="mb-2"><a href="index.php#features" class="text-decoration-none text-muted">Features</a></li>
                    <li class="mb-2"><a href="index.php#process" class="text-decoration-none text-muted">How it Works</a></li>
                </ul>
            </div>
            <div class="col-lg-2 col-md-6 text-center text-md-start">
                <h6 class="fw-bold mb-3">Legal</h6>
                <ul class="list-unstyled text-muted small">
                    <li class="mb-2"><a href="privacy_policy.php" class="text-decoration-none text-muted">Privacy Policy</a></li>
                    <li class="mb-2"><a href="terms_of_service.php" class="text-decoration-none text-muted">Terms of Service</a></li>
                </ul>
            </div>
            <div class="col-lg-4 col-md-6 text-center text-md-start">
                <h6 class="fw-bold mb-3">Contact Support</h6>
                <p class="text-muted small mb-3">Need help? Reach out to our support team.</p>
                <a href="#" id="contactBtn" class="btn btn-outline-primary btn-sm">Contact Us</a>
            </div>
        </div>
        <div class="border-top mt-5 pt-4 text-center text-muted small">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> VoteSecure System. All rights reserved.</p>
        </div>
    </div>
</footer>

<!-- Back to Top Button -->
<button id="backToTop" class="back-to-top" title="Back to Top">
    <i class="fas fa-arrow-up"></i>
</button>

<!-- Contact Modal -->
<div id="contactModal" class="modal">
    <div class="modal-content">
        <span class="close-modal">&times;</span>
        <div class="text-center mb-4">
            <h3 class="card-title" style="font-size: 1.5rem;">Contact Support</h3>
            <p class="text-muted">We're here to help with your election needs.</p>
        </div>
        <form id="contactForm">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <div class="mb-3">
                <label class="text-muted" style="font-size: 0.9rem; margin-bottom: 0.5rem; display: block; font-weight: 500;">Your Name</label>
                <input type="text" name="name" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="text-muted" style="font-size: 0.9rem; margin-bottom: 0.5rem; display: block; font-weight: 500;">Email Address</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="mb-4">
                <label class="text-muted" style="font-size: 0.9rem; margin-bottom: 0.5rem; display: block; font-weight: 500;">Message</label>
                <textarea name="message" class="form-control" rows="4" required></textarea>
            </div>
            <button type="submit" class="btn btn-primary w-100">Send Message</button>
        </form>
    </div>
</div>

<!-- Cookie Consent Banner -->
<div id="cookieBanner" class="cookie-banner">
    <div class="cookie-content">
        <div>
            <h4 style="margin-bottom: 0.5rem;">We value your privacy</h4>
            <p class="text-muted" style="margin-bottom: 0; font-size: 0.9rem;">
                We use cookies to enhance your browsing experience and analyze our traffic. By clicking "Accept All", you consent to our use of cookies.
            </p>
        </div>
        <div style="display: flex; gap: 1rem;">
            <button id="acceptCookies" class="btn btn-primary">Accept All</button>
            <button id="rejectCookies" class="btn" style="border: 1px solid #dee2e6;">Reject</button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Back to Top Button Logic
    const backToTopBtn = document.getElementById('backToTop');
    
    if (backToTopBtn) {
        window.addEventListener('scroll', () => {
            if (window.scrollY > 300) {
                backToTopBtn.classList.add('visible');
            } else {
                backToTopBtn.classList.remove('visible');
            }
        });

        backToTopBtn.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    // Theme Toggle Logic
    const themeToggleBtn = document.getElementById('theme-toggle');
    const themeIcon = themeToggleBtn ? themeToggleBtn.querySelector('i') : null;
    const htmlElement = document.documentElement;

    // Load saved theme from local storage
    const savedTheme = localStorage.getItem('theme');
    if (savedTheme) {
        htmlElement.setAttribute('data-theme', savedTheme);
        if (savedTheme === 'dark' && themeIcon) {
            themeIcon.classList.remove('fa-moon');
            themeIcon.classList.add('fa-sun');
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

    // Scroll Animation Trigger (Intersection Observer)
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.animationPlayState = 'running';
                observer.unobserve(entry.target);
            }
        });
    });

    // Pause animations initially and observe
    document.querySelectorAll('.animate-fade-up').forEach(el => {
        el.style.animationPlayState = 'paused';
        observer.observe(el);
    });

    // Contact Modal Logic
    const contactModal = document.getElementById('contactModal');
    const contactBtn = document.getElementById('contactBtn');
    const closeBtn = document.querySelector('.close-modal');

    if (contactBtn && contactModal) {
        contactBtn.addEventListener('click', (e) => {
            e.preventDefault();
            contactModal.style.display = 'block';
        });

        closeBtn.addEventListener('click', () => {
            contactModal.style.display = 'none';
        });

        window.addEventListener('click', (e) => {
            if (e.target == contactModal) {
                contactModal.style.display = 'none';
            }
        });
    }

    // Contact Form Submission
    const contactForm = document.getElementById('contactForm');
    if (contactForm) {
        contactForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const btn = contactForm.querySelector('button[type="submit"]');
            const originalText = btn.innerText;
            btn.innerText = 'Sending...';
            btn.disabled = true;

            const formData = new FormData(contactForm);

            fetch('send_contact.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    alert(data.message);
                    contactModal.style.display = 'none';
                    contactForm.reset();
                } else {
                    alert(data.message || 'An error occurred.');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while sending the message.');
            })
            .finally(() => {
                btn.innerText = originalText;
                btn.disabled = false;
            });
        });
    }

    // Cookie Banner Logic
    const cookieBanner = document.getElementById('cookieBanner');
    if (cookieBanner && !localStorage.getItem('cookieConsent')) {
        setTimeout(() => cookieBanner.style.display = 'block', 1000);
    }
    document.getElementById('acceptCookies')?.addEventListener('click', () => { localStorage.setItem('cookieConsent', 'accepted'); cookieBanner.style.display = 'none'; });
    document.getElementById('rejectCookies')?.addEventListener('click', () => { localStorage.setItem('cookieConsent', 'rejected'); cookieBanner.style.display = 'none'; });
</script>

</body>
</html>
