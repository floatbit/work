<?php
if (is_file(__DIR__.'/config/auth.local.php')) require __DIR__.'/config/auth.local.php';
$manifestFile = __DIR__ . '/dist/.vite/manifest.json';
$entry = is_file($manifestFile) ? (json_decode(file_get_contents($manifestFile), true)['src/main.js'] ?? null) : null;
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><script>try{const saved=localStorage.getItem('work-theme'),theme=['light','dark','ink-periwinkle'].includes(saved)?saved:matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';document.documentElement.dataset.theme=theme==='ink-periwinkle'?'dark':theme;document.documentElement.dataset.palette=theme}catch(e){document.documentElement.dataset.theme=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'}</script><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#f6f5f1"><title>Work</title><link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%232f6455'/%3E%3Cpath d='m13 21 8 25 11-20 11 20 8-25' fill='none' stroke='%23fff' stroke-width='5' stroke-linejoin='round'/%3E%3C/svg%3E">
<?php foreach (($entry['css'] ?? []) as $css): ?><link rel="stylesheet" href="/dist/<?= htmlspecialchars($css, ENT_QUOTES) ?>"><?php endforeach; ?>
</head><body><div id="app"><?php if (!$entry): ?><p style="font-family:system-ui;padding:3rem">Run <code>npm install && npm run build</code> to prepare your board.</p><?php endif; ?></div><?php if ($entry): ?><script type="module" src="/dist/<?= htmlspecialchars($entry['file'], ENT_QUOTES) ?>"></script><?php endif; ?></body></html>
