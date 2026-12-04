<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>About Us — Eckose POS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&family=Inter:wght@400;500;600&family=DM+Sans:wght@500;700&display=swap" rel="stylesheet">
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

  /* Navbar (Identical to storefront) */
  .navbar { display: flex; align-items: center; justify-content: space-between; height: 72px; padding: 0 40px; background: var(--paper); border-bottom: 1px solid var(--platinum); position: sticky; top: 0; z-index: 100; }
  .brand { display: flex; align-items: center; gap: 12px; }
  .brand__name { font-family: var(--font-display); font-weight: 500; font-size: 16px; letter-spacing: -.012em; color: var(--carbon); }
  .brand__name span { color: #b3b3b3; margin-left: 4px; font-weight: 400; }
  .nav-links { display: flex; gap: 32px; }
  .nav-links a { font-size: 14px; font-weight: 500; color: var(--slate); transition: color 0.2s; }
  .nav-links a:hover, .nav-links a.active { color: var(--carbon); }
  .staff-login { font-size: 14px; font-weight: 500; color: var(--blue); border: 1px solid var(--blue); padding: 10px 20px; border-radius: 4px; transition: all 0.2s; }
  .staff-login:hover { background: rgba(0, 106, 255, 0.05); }

  /* Hero */
  .hero { background: var(--obsidian); padding: 100px 40px; text-align: center; color: #fff; }
  .hero h1 { font-family: var(--font-display); font-size: 48px; font-weight: 400; margin-bottom: 16px; letter-spacing: -0.6px; }
  .hero p { font-size: 18px; color: #b3b3b3; max-width: 600px; margin: 0 auto; line-height: 1.6; }

  /* Content */
  .container { max-width: 1000px; margin: 0 auto; padding: 80px 40px; }
  .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 60px; align-items: center; margin-bottom: 80px; }
  .grid-2 h2 { font-family: var(--font-display); font-size: 32px; font-weight: 500; margin-bottom: 20px; letter-spacing: -0.5px; }
  .grid-2 p { font-size: 16px; color: var(--slate); line-height: 1.8; margin-bottom: 16px; }
  
  .values-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; }
  .value-card { background: var(--paper); padding: 32px; border-radius: 12px; border: 1px solid var(--platinum); text-align: center; }
  .value-icon { width: 56px; height: 56px; background: rgba(0, 106, 255, 0.1); color: var(--blue); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 24px; margin: 0 auto 20px auto; }
  .value-card h3 { font-family: var(--font-display); font-size: 20px; margin-bottom: 12px; }
  .value-card p { font-size: 14px; color: var(--slate); line-height: 1.6; }

  @media (max-width: 768px) { .grid-2 { grid-template-columns: 1fr; } .values-grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>

<nav class="navbar">
  <a href="index.php" class="brand">
    <svg width="36" height="36" viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">
      <circle cx="35" cy="35" r="15" fill="#006aff" /><circle cx="65" cy="35" r="15" fill="#1a1a1a" fill-opacity="0.7" />
      <circle cx="35" cy="65" r="15" fill="#1a1a1a" fill-opacity="0.7" /><circle cx="65" cy="65" r="15" fill="#006aff" />
    </svg>
    <div class="brand__name">ECKOSE<span>POINT OF SALE</span></div>
  </a>
  <div class="nav-links">
    <a href="index.php">Shop</a>
    <a href="support.php">Support</a>
    <a href="about.php" class="active">About</a>
  </div>
  <a href="login.php" class="staff-login"><i class="fas fa-lock"></i> Staff Portal</a>
</nav>

<div class="hero">
  <h1>Our Story</h1>
  <p>Your trusted source for the latest tech—premium quality, fast performance, and lasting reliability.</p>
</div>

<div class="container">
  <div class="grid-2">
    <div>
      <h2>Built for the modern era.</h2>
      <p>Eckose Techs was founded with a simple mission; to make premium technology accessible to everyone. Whether you’re a student, professional, or gamer, you deserve tools that work as hard as you do.</p>
      <p>We carefully curate every product in our catalog, offering only devices and accessories that meet our strict standards for performance, quality, and durability.</p>
    </div>
    <div>
      <!-- Placeholder image for About page -->
      <img src="https://images.unsplash.com/photo-1498050108023-c5249f4df085?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Tech workspace" style="width: 100%; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.1);">
    </div>
  </div>

  <h2 style="font-family: var(--font-display); font-size: 32px; text-align: center; margin-bottom: 40px;">Our Core Values</h2>
  <div class="values-grid">
    <div class="value-card">
      <div class="value-icon"><i class="fas fa-shield-alt"></i></div>
      <h3>Guaranteed Quality</h3>
      <p>Every product is verified for authenticity and covered by a full manufacturer warranty.</p>
    </div>
    <div class="value-card">
      <div class="value-icon"><i class="fas fa-truck-fast"></i></div>
      <h3>Fast Delivery</h3>
      <p>We process and dispatch orders quickly, so your tech arrives right when you need it.</p>
    </div>
    <div class="value-card">
      <div class="value-icon"><i class="fas fa-headset"></i></div>
      <h3>Dedicated Support</h3>
      <p>Our team is always ready to help with any questions, concerns, or issues you may have.</p>
    </div>
  </div>
</div>

</body>
</html>