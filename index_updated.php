<?php
require_once 'includes/config.php';
$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['contact_submit'])) {
    require_once 'includes/db.php';
    $name    = trim($_POST['name'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $service = trim($_POST['service'] ?? '');
    $message = trim($_POST['message'] ?? '');

    // Server-side validation
    if ($name === '' || $phone === '' || $email === '') {
        $error = "Name, Phone and Email are required.";
    } elseif (!preg_match('/^[A-Za-z .]+$/', $name)) {
        $error = "Name can only contain letters.";
    } elseif (!preg_match('/^[0-9]{10}$/', $phone)) {
        $error = "Phone number must be exactly 10 digits.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        $stmt = $conn->prepare("INSERT INTO contacts (name,phone,email,address,service_type,message) VALUES (?,?,?,?,?,?)");
        if ($stmt && $stmt->bind_param('ssssss', $name, $phone, $email, $address, $service, $message) && $stmt->execute()) {
            $success = "Thank you, $name! Your enquiry has been sent successfully. We will contact you shortly.";
        } else {
            $error = "Sorry, your enquiry could not be saved. Please call or WhatsApp us on 99798 56856.";
        }
    }

    // Popup / AJAX submissions get a JSON reply instead of the full page
    if (!empty($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => $success !== '',
            'name'    => $name,
            'message' => $success !== '' ? $success : $error,
        ]);
        exit;
    }
}

// Enquiry form fields — used by both the Contact section form and the popup form
function render_enquiry_fields() { ?>
          <input type="hidden" name="contact_submit" value="1">
          <div class="form-alert" role="alert" hidden></div>
          <div class="form-row">
            <div class="form-group">
              <label><i class="fas fa-user"></i> Full Name *</label>
              <input type="text" name="name" placeholder="Your full name (letters only)" required
                     pattern="[A-Za-z .]+" title="Name can only contain letters"
                     oninput="this.value=this.value.replace(/[^A-Za-z .]/g,'')">
            </div>
            <div class="form-group">
              <label><i class="fas fa-phone"></i> Phone Number *</label>
              <input type="tel" name="phone" placeholder="10-digit mobile number" required
                     inputmode="numeric" maxlength="10" pattern="[0-9]{10}"
                     title="Enter exactly 10 digits"
                     oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)">
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label><i class="fas fa-envelope"></i> Email *</label>
              <input type="email" name="email" placeholder="your@email.com" required>
            </div>
            <div class="form-group">
              <label><i class="fas fa-cogs"></i> Service Required</label>
              <select name="service">
                <option value="">-- Select Service --</option>
                <option value="Earthing Specialist">Earthing Specialist</option>
                <option value="Water Tubewell">Water Tubewell</option>
                <option value="Borewell - Solar">Borewell Services - Solar</option>
                <option value="Borewell - Wind Mill">Borewell Services - Wind Mill</option>
                <option value="Mining">Mining</option>
                <option value="Rent Borewell Machine">Rent Borewell Machine</option>
                <option value="Company Work">Company Work / Projects</option>
                <option value="Other">Other</option>
              </select>
            </div>
          </div>
          <div class="form-group full">
            <label><i class="fas fa-map-marker-alt"></i> Address</label>
            <textarea name="address" placeholder="Full address – house/farm, village, taluka, district (helps us reach the right location)" rows="2"></textarea>
          </div>
          <div class="form-group full">
            <label><i class="fas fa-comment-alt"></i> Message</label>
            <textarea name="message" placeholder="Tell us about your requirement..." rows="4"></textarea>
          </div>
          <button type="submit" class="submit-btn">
            <i class="fas fa-paper-plane"></i> Send Enquiry
          </button>
<?php }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta name="google-site-verification" content="EI341rKASsR9DBjkkTqW0uEVRxxbZS7DfvUjeabHC_g" />
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jain Drilling - Trusted Borewell Solutions | Jamnagar, Gujarat</title>
<link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?>">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<style>
/* Services: 3 cards per row on desktop (6 cards = 3 x 2) */
.services-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    align-items: stretch;
}
.service-icon.rent { background: rgba(28,109,181,0.2); color: var(--blue); }
.service-icon.company { background: rgba(227,30,36,0.2); color: var(--red); }

.services-grid .service-card {
    display: flex;
    flex-direction: column;
    height: 100%;
    padding: 25px 20px;
}

.services-grid .service-card h3 {
    font-size: 1.15rem;
    line-height: 1.35;
    min-height: 62px;
}

.services-grid .service-card p {
    font-size: 0.88rem;
    line-height: 1.6;
}

.services-grid .service-card ul {
    margin-bottom: 20px;
}

.services-grid .service-card .service-btn {
    margin-top: auto;
}

/* Tablet */
@media (max-width: 1000px) {
    .services-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

/* Mobile */
@media (max-width: 600px) {
    .services-grid {
        grid-template-columns: 1fr;
    }
}
</style>

</head>
<body>

<!-- NAVBAR -->
<nav class="navbar" id="navbar">
  <div class="nav-container">
    <div class="nav-logo">
      <span class="logo-jain">JAIN</span><span class="logo-drilling"> DRILLING</span>
      <small>Since 1984 &middot; Trusted Borewell Solutions</small>
    </div>
    <button class="nav-toggle" id="navToggle"><i class="fas fa-bars"></i></button>
    <ul class="nav-links" id="navLinks">
      <li><a href="#home">Home</a></li>
      <li><a href="#about">About</a></li>
      <li><a href="#services">Services</a></li>
      <li><a href="#why-us">Why Us</a></li>
      <li><a href="#contact">Contact</a></li>
    </ul>
  </div>
</nav>

<!-- HERO -->
<section class="hero" id="home">
  <div class="hero-overlay"></div>
  <div class="hero-content">
    <div class="hero-badge">Trusted Since 1984</div>
    <h1 class="hero-title">
      <span class="red">JAIN</span> <span class="white">DRILLING</span>
    </h1>
    <p class="hero-tagline">★ TRUSTED BOREWELL SOLUTIONS SINCE 1984 ★</p>
    <p class="hero-sub">Expert Borewell Drilling, Earthing & Solar/Wind Mill Services<br>Jamnagar, Gujarat</p>
    <div class="hero-phones">
      <a href="https://wa.me/919979856856" class="phone-btn whatsapp">
        <i class="fab fa-whatsapp"></i> 99798 56856
      </a>
      <a href="tel:9979856856" class="phone-btn call">
        <i class="fas fa-phone"></i> 99798 56856
      </a>
    </div>
    <a href="#contact" class="hero-cta">Get Free Quote <i class="fas fa-arrow-right"></i></a>
  </div>
  <div class="hero-scroll"><i class="fas fa-chevron-down"></i></div>
</section>

<!-- STATS BANNER -->
<section class="stats-banner">
  <div class="stats-container">
    <div class="stat-item">
      <i class="fas fa-water"></i>
      <h3>500+</h3>
      <p>Borewells Drilled</p>
    </div>
    <div class="stat-item">
      <i class="fas fa-bolt"></i>
      <h3>300+</h3>
      <p>Earthing Projects</p>
    </div>
    <div class="stat-item">
      <i class="fas fa-solar-panel"></i>
      <h3>200+</h3>
      <p>Solar Installations</p>
    </div>
    <div class="stat-item">
      <i class="fas fa-smile"></i>
      <h3>1000+</h3>
      <p>Happy Customers</p>
    </div>
  </div>
</section>

<!-- ABOUT -->
<section class="about-section" id="about">
  <div class="container">
    <div class="section-header">
      <span class="section-tag">About Us</span>
      <h2>Who We Are</h2>
      <div class="underline"></div>
    </div>
    <div class="about-grid">
      <div class="about-text">
        <h3>Jain Drilling – <span>Trusted Borewell Solutions</span></h3>
        <p>Jain Drilling, led by <strong>Dilip Solani</strong>, has been serving Jamnagar, Gujarat <strong>since 1984</strong>. It is one of the most trusted borewell drilling companies in the region, and with over four decades of experience and modern equipment, we deliver reliable water solutions to homes, farms, and industries.</p>
        <p>Our expert team handles everything from borewell drilling and earthing to solar-powered pump installations, ensuring you get water where it matters most.</p>
        <ul class="about-features">
          <li><i class="fas fa-check-circle"></i> Modern Drilling Equipment</li>
          <li><i class="fas fa-check-circle"></i> Experienced & Skilled Team</li>
          <li><i class="fas fa-check-circle"></i> On-Time Project Completion</li>
          <li><i class="fas fa-check-circle"></i> Affordable & Transparent Pricing</li>
          <li><i class="fas fa-check-circle"></i> Service Across Jamnagar District</li>
        </ul>
        <div class="owner-card">
          <div class="owner-icon"><i class="fas fa-user-tie"></i></div>
          <div>
            <strong>Dilip Solani</strong>
            <span>Proprietor, Jain Drilling</span>
          </div>
        </div>
      </div>
      <div class="about-info">
        <div class="info-card">
          <i class="fas fa-map-marker-alt"></i>
          <h4>Location</h4>
          <p>Jamnagar, Gujarat, India</p>
        </div>
        <div class="info-card">
          <i class="fab fa-whatsapp"></i>
          <h4>WhatsApp</h4>
          <p><a href="https://wa.me/919979856856">99798 56856</a></p>
        </div>
        <div class="info-card">
          <i class="fas fa-phone-alt"></i>
          <h4>Call Us</h4>
          <p><a href="tel:9979856856">99798 56856</a></p>
        </div>
        <div class="info-card highlight">
          <i class="fas fa-clock"></i>
          <h4>Working Hours</h4>
          <p>Mon – Sat: 8 AM – 7 PM<br>Emergency: 24/7</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- SERVICES -->
<section class="services-section" id="services">
  <div class="container">
    <div class="section-header white-header">
      <span class="section-tag light">Our Services</span>
      <h2>What We Offer</h2>
      <div class="underline yellow"></div>
    </div>
    <div class="services-grid">
      <div class="service-card">
        <div class="service-icon earth">
          <i class="fas fa-bolt"></i>
        </div>
        <h3>Earthing Specialist</h3>
        <p>Professional earthing solutions for homes, industries, and agricultural land. We ensure safe and effective grounding for electrical protection.</p>
        <ul>
          <li>Pipe Earthing</li>
          <li>Plate Earthing</li>
          <li>Chemical Earthing</li>
          <li>Maintenance & Testing</li>
        </ul>
        <a href="#contact" class="service-btn">Get Quote</a>
      </div>
      <div class="service-card featured">
        <div class="service-badge">Most Popular</div>
        <div class="service-icon water">
          <i class="fas fa-water"></i>
        </div>
        <h3>Water Tubewell</h3>
        <p>Expert water tubewell drilling with modern Rotary + DTH (Air Compressor) drilling machines. We ensure maximum water yield with proper casing and development.</p>
        <ul>
          <li>Deep Borewell Drilling</li>
          <li>Casing Pipe Installation</li>
          <li>Pump Installation</li>
          <li>Water Testing</li>
        </ul>
        <a href="#contact" class="service-btn">Get Quote</a>
      </div>
      <div class="service-card">
        <div class="service-icon solar">
          <i class="fas fa-solar-panel"></i>
        </div>
        <h3>Solar &amp; Wind Mill Borewell</h3>
        <p>Eco-friendly solar and wind mill powered borewell systems for farms and rural areas. Save electricity with sustainable water solutions.</p>
        <ul>
          <li>Solar Pump Installation</li>
          <li>Wind Mill Setup</li>
          <li>Panel Maintenance</li>
          <li>Remote Monitoring</li>
        </ul>
        <a href="#contact" class="service-btn">Get Quote</a>
      </div>
      <div class="service-card">
        <div class="service-icon mining">
          <i class="fas fa-mountain"></i>
        </div>
        <h3>Mining</h3>
        <p>Specialized mining and exploration bore drilling for mineral survey and industrial projects, using heavy-duty rigs for accurate core sampling and site assessment.</p>
        <ul>
          <li>Exploration Drilling</li>
          <li>Core Sampling</li>
          <li>Site Survey Support</li>
          <li>Industrial Mining Bores</li>
        </ul>
        <a href="#contact" class="service-btn">Get Quote</a>
      </div>
      <div class="service-card">
        <div class="service-icon rent">
          <i class="fas fa-truck-moving"></i>
        </div>
        <h3>Rent Borewell Machine</h3>
        <p>Rent our modern borewell drilling machines on a daily or project basis. We provide the machine only — reliable Rotary + DTH rigs ready for your site.</p>
        <ul>
          <li>Rotary + DTH Rigs on Rent</li>
          <li>Machine-Only Rental</li>
          <li>Daily / Project Basis</li>
          <li>On-Site Delivery</li>
        </ul>
        <a href="#contact" class="service-btn">Get Quote</a>
      </div>
      <div class="service-card">
        <div class="service-icon company">
          <i class="fas fa-building"></i>
        </div>
        <h3>Company Work</h3>
        <p>We take on bulk and contract borewell work for companies, builders, industries, and government projects with proper documentation and timely completion.</p>
        <ul>
          <li>Corporate &amp; Industrial Projects</li>
          <li>Builder / Contractor Tie-ups</li>
          <li>Government Project Work</li>
          <li>Bulk Drilling Contracts</li>
        </ul>
        <a href="#contact" class="service-btn">Get Quote</a>
      </div>
    </div>
  </div>
</section>

<!-- WHY CHOOSE US -->
<section class="why-section" id="why-us">
  <div class="container">
    <div class="section-header">
      <span class="section-tag">Why Jain Drilling</span>
      <h2>Why Choose Us?</h2>
      <div class="underline"></div>
    </div>
    <div class="why-grid">
      <div class="why-card">
        <div class="why-num">01</div>
        <i class="fas fa-tools"></i>
        <h4>Modern Equipment</h4>
        <p>We use latest Rotary + DTH (Air Compressor) drilling machines for fast and accurate borewell drilling at any depth.</p>
      </div>
      <div class="why-card">
        <div class="why-num">02</div>
        <i class="fas fa-certificate"></i>
        <h4>Experienced Team</h4>
        <p>Our skilled drillers and technicians have years of hands-on experience across Gujarat.</p>
      </div>
      <div class="why-card">
        <div class="why-num">03</div>
        <i class="fas fa-rupee-sign"></i>
        <h4>Affordable Rates</h4>
        <p>Transparent pricing with no hidden charges. Best quality service at reasonable cost.</p>
      </div>
      <div class="why-card">
        <div class="why-num">04</div>
        <i class="fas fa-headset"></i>
        <h4>24/7 Support</h4>
        <p>We are available round the clock for emergency drilling and pump breakdown support.</p>
      </div>
      <div class="why-card">
        <div class="why-num">05</div>
        <i class="fas fa-map-marked-alt"></i>
        <h4>Wide Coverage</h4>
        <p>Serving all villages and towns across Jamnagar district and surrounding areas.</p>
      </div>
      <div class="why-card">
        <div class="why-num">06</div>
        <i class="fas fa-shield-alt"></i>
        <h4>Quality Guarantee</h4>
        <p>We use ISI marked pipes and materials and provide complete guarantee on our work.</p>
      </div>
    </div>
  </div>
</section>

<!-- CONTACT -->
<section class="contact-section" id="contact">
  <div class="container">
    <div class="section-header white-header">
      <span class="section-tag light">Get In Touch</span>
      <h2>Contact Us</h2>
      <div class="underline yellow"></div>
    </div>
    <div class="contact-grid">
      <div class="contact-info">
        <h3>Reach Us Directly</h3>
        <div class="contact-item">
          <i class="fab fa-whatsapp"></i>
          <div>
            <strong>WhatsApp</strong>
            <a href="https://wa.me/919979856856">99798 56856</a>
          </div>
        </div>
        <div class="contact-item">
          <i class="fas fa-phone-alt"></i>
          <div>
            <strong>Call</strong>
            <a href="tel:9979856856">99798 56856</a>
          </div>
        </div>
        <div class="contact-item">
          <i class="fas fa-envelope"></i>
          <div>
            <strong>Email</strong>
            <a href="mailto:dilipsolani510@gmail.com">dilipsolani510@gmail.com</a>
          </div>
        </div>
        <div class="contact-item">
          <i class="fas fa-map-marker-alt"></i>
          <div>
            <strong>Location</strong>
            <span>Jamnagar, Gujarat, India</span>
          </div>
        </div>
        <div class="contact-item">
          <i class="fas fa-user-tie"></i>
          <div>
            <strong>Proprietor</strong>
            <span>Dilip Solani</span>
          </div>
        </div>
        <div class="services-quick">
          <h4>Our Services</h4>
          <span><i class="fas fa-check"></i> Earthing Specialist</span>
          <span><i class="fas fa-check"></i> Water Tubewell</span>
          <span><i class="fas fa-check"></i> Solar & Wind Mill Borewell</span>
          <span><i class="fas fa-check"></i> Mining</span>
          <span><i class="fas fa-check"></i> Rent Borewell Machine</span>
          <span><i class="fas fa-check"></i> Company Work / Projects</span>
        </div>
      </div>
      <div class="contact-form-wrap">
        <h3>Send Enquiry</h3>
        <?php if ($error): ?>
        <div class="alert error"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="POST" class="contact-form js-enquiry-form">
<?php render_enquiry_fields(); ?>
        </form>
      </div>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer class="footer">
  <div class="footer-top">
    <div class="footer-brand">
      <h2><span class="red">JAIN</span> <span class="blue">DRILLING</span></h2>
      <p>Trusted Borewell Solutions</p>
      <p class="footer-loc"><i class="fas fa-map-marker-alt"></i> Jamnagar, Gujarat</p>
    </div>
    <div class="footer-links">
      <h4>Quick Links</h4>
      <a href="#home">Home</a>
      <a href="#about">About</a>
      <a href="#services">Services</a>
      <a href="#contact">Contact</a>
    </div>
    <div class="footer-services">
      <h4>Services</h4>
      <a href="#services">Earthing Specialist</a>
      <a href="#services">Water Tubewell</a>
      <a href="#services">Solar Borewell</a>
      <a href="#services">Wind Mill Borewell</a>
      <a href="#services">Mining</a>
      <a href="#services">Rent Borewell Machine</a>
      <a href="#services">Company Work</a>
    </div>
    <div class="footer-contact">
      <h4>Contact</h4>
      <p><i class="fab fa-whatsapp"></i> <a href="https://wa.me/919979856856">99798 56856</a></p>
      <p><i class="fas fa-phone"></i> <a href="tel:9979856856">99798 56856</a></p>
      <p><i class="fas fa-envelope"></i> <a href="mailto:dilipsolani510@gmail.com">dilipsolani510@gmail.com</a></p>
      <p><i class="fas fa-user"></i> Dilip Solani</p>
    </div>
  </div>
  <div class="footer-bottom">
    <p>&copy; <?= date('Y') ?> Jain Drilling. All Rights Reserved. | Jamnagar, Gujarat</p>
  </div>
</footer>

<!-- FLOATING CALL BUTTONS -->
<div class="float-btns">
  <a href="#contact" class="float-enquiry" data-enquiry="" title="Send Enquiry"><i class="fas fa-envelope"></i></a>
  <a href="https://wa.me/919979856856" class="float-wa" title="WhatsApp"><i class="fab fa-whatsapp"></i></a>
  <a href="tel:9979856856" class="float-call" title="Call"><i class="fas fa-phone"></i></a>
</div>

<!-- ENQUIRY POPUP -->
<div class="modal-overlay" id="enquiryModal" aria-hidden="true">
  <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="enquiryModalTitle">
    <button type="button" class="modal-close" data-close-modal aria-label="Close"><i class="fas fa-times"></i></button>
    <div class="modal-head">
      <h3 id="enquiryModalTitle"><i class="fas fa-paper-plane"></i> Send Enquiry</h3>
      <p>Fill in your details and we will call you back shortly.</p>
    </div>
    <form method="POST" class="contact-form js-enquiry-form">
<?php render_enquiry_fields(); ?>
    </form>
  </div>
</div>

<!-- SUCCESS POPUP -->
<div class="modal-overlay<?= $success ? ' open' : '' ?>" id="successModal" aria-hidden="<?= $success ? 'false' : 'true' ?>">
  <div class="modal-box success-box" role="alertdialog" aria-modal="true" aria-labelledby="successTitle">
    <button type="button" class="modal-close" data-close-modal aria-label="Close"><i class="fas fa-times"></i></button>
    <div class="success-icon"><i class="fas fa-check"></i></div>
    <h3 id="successTitle">Enquiry Sent Successfully!</h3>
    <p id="successText"><?= $success ? htmlspecialchars($success) : 'Thank you! We will contact you shortly.' ?></p>
    <p class="success-note">For urgent work, call or WhatsApp <a href="tel:9979856856">99798 56856</a></p>
    <button type="button" class="submit-btn" data-close-modal>OK</button>
  </div>
</div>

<script src="assets/js/main.js?v=<?= @filemtime(__DIR__ . '/assets/js/main.js') ?>"></script>
</body>
</html>
