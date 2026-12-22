<?php
// Server-rendered article page: article.php?slug=<slug>
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

$slug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : '';
$article = null;
$failed = false;
if ($slug !== '' && strlen($slug) <= 150) {
    try {
        require __DIR__ . '/config.php';
        $stmt = $pdo->prepare('SELECT slug, title, summary, body, image, external_url, tags, published_at
                               FROM Article WHERE slug = ? AND is_published = 1 LIMIT 1');
        $stmt->execute([$slug]);
        $article = $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        error_log('article.php: ' . $e->getMessage());
        $failed = true;
    }
}

if ($article) {
    $ext = trim((string)($article['external_url'] ?? ''));
    if ($ext !== '' && trim((string)$article['body']) === '' && preg_match('#^https?://#i', $ext)) {
        header('Location: ' . $ext, true, 302);
        exit;
    }
} else {
    http_response_code($failed ? 500 : 404);
}

$title = $article ? $article['title'] : ($failed ? 'Article unavailable' : 'Article not found');
$desc = $article ? trim((string)$article['summary']) : '';
if ($article && $desc === '') {
    $plain = trim(preg_replace('/\s+/u', ' ', (string)$article['body']));
    $desc = mb_strlen($plain) > 160 ? mb_substr($plain, 0, 157) . '...' : $plain;
}
if ($desc === '') { $desc = 'News and insights from Noesis Ventures.'; }
$pageTitle = $title . ' | Noesis Ventures';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= h($pageTitle) ?></title>
  <meta name="description" content="<?= h($desc) ?>" />
  <meta property="og:title" content="<?= h($pageTitle) ?>" />
  <meta property="og:description" content="<?= h($desc) ?>" />
  <meta property="og:image" content="Pictures/N_logo.png" />
  <link rel="icon" type="image/png" href="Pictures/N_logo.png" />
  <meta name="theme-color" content="#0a1020" />
  <meta property="og:type" content="website" />
  <meta property="og:site_name" content="Noesis Ventures" />
  <meta name="twitter:card" content="summary" />

  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link
    href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Lora:wght@400;500;600&display=swap"
    rel="stylesheet"
  >

  <!-- Styles -->
  <link rel="stylesheet" href="style.css" />
  <link rel="stylesheet" href="content.css" />
</head>
<body>
  <a class="skip-link" href="#main">Skip to main content</a>
  <!-- NAVBAR -->
  <header class="navbar">
    <a href="index.html" class="logo">
        <img src="Pictures/N_logo.png" alt="Noesis Ventures Logo" class="logo-icon" />
        <h1>OESIS VENTURES</h1>
    </a>

    <!-- Mobile toggle -->
    <button class="nav-toggle" aria-label="Toggle navigation" aria-expanded="false">
      <span></span>
      <span></span>
    </button>

    <nav class="nav-links">
      <ul>
        <li><a href="about.html">About</a></li>
        <li><a href="portfolio.html">Portfolio</a></li>
        <li><a href="team.html">Team</a></li>
        <li><a href="news.html">News</a></li>
        <li><a href="careers.html">Careers</a></li>
        <li><a href="contact.html">Application</a></li>
      </ul>
    </nav>
  </header>

  <main id="main" class="careers-main">
    <section class="careers-hero">
      <h2><?= h(mb_strtoupper($title)) ?></h2>
<?php if ($article): ?>
      <p><?php if ($article['summary']): ?><?= h($article['summary']) ?><?php else: ?>Noesis Ventures insights<?php endif; ?></p>
<?php else: ?>
      <p><?= $failed ? 'Please try again later.' : 'We could not find that article.' ?></p>
<?php endif; ?>
    </section>

    <section class="prose-section">
      <div class="prose article-prose">
<?php if ($article):
    $ts = strtotime((string)$article['published_at']);
    $tags = array_filter(array_map('trim', explode(',', (string)$article['tags'])));
?>
        <p class="article-meta">
          <?php if ($ts): ?><time datetime="<?= h(date('Y-m-d', $ts)) ?>"><?= h(date('F j, Y', $ts)) ?></time><?php endif; ?>
          <?php foreach ($tags as $tag): ?><span class="article-tag"><?= h($tag) ?></span><?php endforeach; ?>
        </p>
<?php if (!empty($article['image'])): ?>
        <img class="article-image" src="<?= h($article['image']) ?>" alt="" loading="lazy" decoding="async">
<?php endif; ?>
<?php
    $paras = preg_split('/\R\s*\R/u', trim((string)$article['body']));
    foreach ($paras as $p) {
        $p = trim($p);
        if ($p !== '') echo '        <p>' . nl2br(h($p), false) . "</p>\n";
    }
    $ext = trim((string)($article['external_url'] ?? ''));
    if ($ext !== '' && preg_match('#^https?://#i', $ext)): ?>
        <p><a href="<?= h($ext) ?>" target="_blank" rel="noopener noreferrer">Read the original source</a></p>
<?php endif; ?>
<?php else: ?>
        <p><?= $failed ? 'This article is temporarily unavailable.' : 'The article you are looking for does not exist or is no longer published.' ?></p>
<?php endif; ?>
        <p><a class="article-back" href="news.html">&larr; Back to news</a></p>
      </div>
    </section>
  </main>

  <!-- FOOTER -->
 <footer>
    <div class="footer-inner">
      <div class="footer-links">
        <a href="about.html">About</a>
        <a href="portfolio.html">Portfolio</a>
        <a href="team.html">Team</a>
        <a href="news.html">News</a>
        <a href="careers.html">Careers</a>
        <a href="contact.html">Application</a>
        <a href="newsletter.html">Newsletter</a>
        <a href="privacy.html">Privacy</a>
        <button type="button" class="footer-link-button" data-cookie-settings>Cookie settings</button>
      </div>
      <div class="contact-info">
        <p>📍 San Francisco</p>
        <p>📧 contact@noesis.vc</p>
        <div class="socials">
          <a href="https://www.linkedin.com" target="_blank" rel="noopener noreferrer"><img src="Pictures/LinkedIn_logo_initials.png" alt="LinkedIn"></a>
          <a href="https://x.com" target="_blank" rel="noopener noreferrer"><img src="Pictures/x.jpg" alt="X (Twitter)"></a>
        </div>
      </div>
    </div>
    <p class="copyright">© 2026 Noesis Ventures. All rights reserved.</p>
  </footer>

  <!-- JS: navbar + scroll reveal -->
<script src="main.js" defer></script>
  <script src="cookies.js" defer></script>
  <script src="analytics.js" defer></script>
</body>
</html>
