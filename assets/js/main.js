// Navbar scroll effect
const navbar = document.getElementById('navbar');
window.addEventListener('scroll', () => {
  navbar.classList.toggle('scrolled', window.scrollY > 50);
});

// Mobile nav toggle
document.getElementById('navToggle').addEventListener('click', () => {
  document.getElementById('navLinks').classList.toggle('open');
});

// Close nav on link click
document.querySelectorAll('.nav-links a').forEach(link => {
  link.addEventListener('click', () => {
    document.getElementById('navLinks').classList.remove('open');
  });
});

// Smooth scroll for anchor links
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
  anchor.addEventListener('click', function(e) {
    if (this.hasAttribute('data-enquiry')) return; // opens the enquiry popup instead
    const target = document.querySelector(this.getAttribute('href'));
    if (target) {
      e.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
});

// Scroll-spy: highlight the nav link of the section currently in view
const spyLinks = Array.from(document.querySelectorAll('.nav-links a[href^="#"]'));
const spySections = spyLinks
  .map(link => document.querySelector(link.getAttribute('href')))
  .filter(Boolean);

function setActive(id) {
  spyLinks.forEach(link => {
    link.classList.toggle('active', link.getAttribute('href') === '#' + id);
  });
}
if (spySections.length) {
  // A section becomes "active" when its top crosses a band ~18% below the navbar.
  // IntersectionObserver is used against the viewport, so it works no matter
  // which element actually scrolls.
  const spyObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) setActive(entry.target.id);
    });
  }, { rootMargin: '-18% 0px -78% 0px', threshold: 0 });
  spySections.forEach(sec => spyObserver.observe(sec));
  // Default the first link active at the very top of the page.
  setActive(spySections[0].id);
}

// Animate elements on scroll
const observer = new IntersectionObserver((entries) => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      entry.target.style.opacity = '1';
      entry.target.style.transform = 'translateY(0)';
    }
  });
}, { threshold: 0.1 });

document.querySelectorAll('.service-card, .why-card, .stat-item, .info-card').forEach(el => {
  el.style.opacity = '0';
  el.style.transform = 'translateY(30px)';
  el.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
  observer.observe(el);
});

// ============================================
// Enquiry popup + success popup
// ============================================
const enquiryModal = document.getElementById('enquiryModal');
const successModal = document.getElementById('successModal');

function openModal(modal) {
  if (!modal) return;
  document.querySelectorAll('.modal-overlay.open').forEach(m => m !== modal && closeModal(m));
  modal.classList.add('open');
  modal.setAttribute('aria-hidden', 'false');
  document.body.classList.add('modal-open');
}
function closeModal(modal) {
  if (!modal) return;
  modal.classList.remove('open');
  modal.setAttribute('aria-hidden', 'true');
  if (!document.querySelector('.modal-overlay.open')) document.body.classList.remove('modal-open');
}

// Page reloaded after a normal (non-JS) submit that succeeded → lock scroll behind the popup
if (successModal && successModal.classList.contains('open')) document.body.classList.add('modal-open');

// "Get Quote" / "Get Free Quote" / floating button → open enquiry popup (pre-selects the service)
document.querySelectorAll('[data-enquiry]').forEach(btn => {
  btn.addEventListener('click', e => {
    e.preventDefault();
    const select = enquiryModal.querySelector('select[name="service"]');
    if (select && btn.dataset.enquiry) select.value = btn.dataset.enquiry;
    openModal(enquiryModal);
    setTimeout(() => enquiryModal.querySelector('input[name="name"]').focus(), 150);
  });
});

// Close: X / OK buttons, click on dark background, Esc key
document.querySelectorAll('.modal-overlay').forEach(modal => {
  modal.addEventListener('click', e => {
    if (e.target === modal || e.target.closest('[data-close-modal]')) closeModal(modal);
  });
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.open').forEach(closeModal);
});

// Submit both enquiry forms without reloading, then show the success popup.
// The browser's built-in validation (required, 10-digit phone, email) runs first —
// this handler only fires once every required detail is filled correctly.
function showFormError(box, msg) {
  box.innerHTML = '<i class="fas fa-exclamation-circle"></i> ';
  box.appendChild(document.createTextNode(msg));
  box.hidden = false;
}
document.querySelectorAll('.js-enquiry-form').forEach(form => {
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const btn = form.querySelector('.submit-btn');
    const alertBox = form.querySelector('.form-alert');
    const btnHtml = btn.innerHTML;
    alertBox.hidden = true;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

    const data = new FormData(form);
    data.append('ajax', '1');
    try {
      const res = await fetch(window.location.pathname, { method: 'POST', body: data });
      const json = await res.json();
      if (json.success) {
        form.reset();
        document.getElementById('successText').textContent = json.message;
        openModal(successModal); // also closes the enquiry popup
      } else {
        showFormError(alertBox, json.message);
      }
    } catch (err) {
      showFormError(alertBox, 'Could not send your enquiry. Please check your connection and try again.');
    } finally {
      btn.disabled = false;
      btn.innerHTML = btnHtml;
    }
  });
});
