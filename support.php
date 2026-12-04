<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Support — Eckose POS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
  :root {
    --blue: #006aff; --carbon: #1a1a1a; --slate: #737373;
    --platinum: #d9d9d9; --cloud: #f2f2f2; --paper: #ffffff; --obsidian: #030303;
    --font-display: 'Inter Tight', sans-serif; --font-text: 'Inter', sans-serif;
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { background: var(--cloud); color: var(--carbon); font-family: var(--font-text); -webkit-font-smoothing: antialiased; }
  a { text-decoration: none; color: inherit; }

  /* Navbar */
  .navbar { display: flex; align-items: center; justify-content: space-between; height: 72px; padding: 0 40px; background: var(--paper); border-bottom: 1px solid var(--platinum); }
  .brand { display: flex; align-items: center; gap: 12px; }
  .brand__name { font-family: var(--font-display); font-weight: 500; font-size: 16px; letter-spacing: -.012em; }
  .brand__name span { color: #b3b3b3; margin-left: 4px; font-weight: 400; }
  .nav-links { display: flex; gap: 32px; }
  .nav-links a { font-size: 14px; font-weight: 500; color: var(--slate); transition: color 0.2s; }
  .nav-links a:hover, .nav-links a.active { color: var(--carbon); }
  .staff-login { font-size: 14px; font-weight: 500; color: var(--blue); border: 1px solid var(--blue); padding: 10px 20px; border-radius: 4px; }

  /* Hero */
  .hero { background: var(--paper); padding: 80px 40px; text-align: center; border-bottom: 1px solid var(--platinum); }
  .hero h1 { font-family: var(--font-display); font-size: 42px; font-weight: 500; margin-bottom: 16px; }
  .hero p { font-size: 16px; color: var(--slate); }

  /* Support Layout */
  .container { max-width: 1000px; margin: 0 auto; padding: 60px 40px; display: grid; grid-template-columns: 1fr 1fr; gap: 60px; }
  
  /* Form */
  .contact-form { background: var(--paper); padding: 40px; border-radius: 12px; border: 1px solid var(--platinum); }
  .contact-form h2 { font-family: var(--font-display); font-size: 24px; margin-bottom: 8px; }
  .contact-form p { color: var(--slate); font-size: 14px; margin-bottom: 24px; }
  .form-group { margin-bottom: 20px; }
  .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 8px; }
  .form-input { width: 100%; padding: 12px; border: 1px solid var(--platinum); border-radius: 4px; font-family: inherit; font-size: 14px; }
  .form-input:focus { outline: none; border-color: var(--blue); }
  .btn-submit { width: 100%; padding: 14px; background: var(--blue); color: #fff; border: none; border-radius: 4px; font-size: 16px; font-weight: 600; cursor: pointer; transition: 0.2s; }
  .btn-submit:hover { background: #0057d1; }

  /* FAQ */
  .faq-section h2 { font-family: var(--font-display); font-size: 24px; margin-bottom: 24px; }
  .faq-item { border-bottom: 1px solid var(--platinum); padding: 20px 0; }
  .faq-item h3 { font-size: 16px; font-weight: 500; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; }
  .faq-item p { font-size: 14px; color: var(--slate); line-height: 1.6; }

  @media (max-width: 768px) { .container { grid-template-columns: 1fr; } }
</style>
</head>
<body>

<nav class="navbar">
  <a href="index.php" class="brand">
    <svg width="36" height="36" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
      <circle cx="35" cy="35" r="15" fill="#006aff" /><circle cx="65" cy="35" r="15" fill="#1a1a1a" fill-opacity="0.7" />
      <circle cx="35" cy="65" r="15" fill="#1a1a1a" fill-opacity="0.7" /><circle cx="65" cy="65" r="15" fill="#006aff" />
    </svg>
    <div class="brand__name">ECKOSE <span>POINT OF SALE SYSTEM</span></div>
  </a>
  <div class="nav-links">
    <a href="index.php">Shop</a>
    <a href="support.php" class="active">Support</a>
    <a href="about.php">About</a>
  </div>
  <a href="login.php" class="staff-login"><i class="fas fa-lock"></i> Staff Portal</a>
</nav>

<div class="hero">
  <h1>How can we help?</h1>
  <p>Get in touch with our team or browse our frequently asked questions for quick answers.</p>
</div>

<div class="container">
  <!-- Contact Form -->
  <div class="contact-form">
    <h2>Send us a message</h2>
    <p>We typically respond within 24 hours.</p>
    <form onsubmit="event.preventDefault(); alert('Message sent successfully! Our support team will contact you soon.'); this.reset();">
      <div class="form-group">
        <label>Full Name</label>
        <input type="text" class="form-input" required placeholder="Your name">
      </div>
      <div class="form-group">
        <label>Email Address</label>
        <input type="email" class="form-input" required placeholder="you@example.com">
      </div>
      <div class="form-group">
        <label>Order Number (Optional)</label>
        <input type="text" class="form-input" placeholder="e.g. #POS-12345">
      </div>
      <div class="form-group">
        <label>How can we help?</label>
        <textarea class="form-input" rows="4" required placeholder="Describe your issue or question..."></textarea>
      </div>
      <button type="submit" class="btn-submit">Submit Request</button>
    </form>
  </div>

  <!-- FAQ -->
  <div class="faq-section">
    <h2>Frequently Asked Questions</h2>
    
    <div class="faq-item">
      <h3>How long does delivery take? <i class="fas fa-chevron-down" style="font-size:12px; color:var(--slate);"></i></h3>
      <p>Deliveries within Nairobi typically take 1-2 business days. Orders outside Nairobi may take 3-5 business days depending on the location.</p>
    </div>
    
    <div class="faq-item">
      <h3>What payment methods do you accept? <i class="fas fa-chevron-down" style="font-size:12px; color:var(--slate);"></i></h3>
      <p>Currently, we operate on a Payment on Delivery basis. You can pay via Cash or M-Pesa when your order arrives.</p>
    </div>
    
    <div class="faq-item">
      <h3>Do you offer warranties? <i class="fas fa-chevron-down" style="font-size:12px; color:var(--slate);"></i></h3>
      <p>Yes, all our brand-new items come with the standard manufacturer warranty. Refurbished items have a 6-month limited warranty.</p>
    </div>
    
    <div class="faq-item">
      <h3>Can I return an item? <i class="fas fa-chevron-down" style="font-size:12px; color:var(--slate);"></i></h3>
      <p>If you receive a faulty item, please contact us immediately. Returns are accepted within 7 days of delivery if the item is in its original packaging.</p>
    </div>
  </div>
</div>

</body>
</html>