<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>bench page</title>
</head>
<body>
<main>
<h1>bench page</h1>
<ul>
<?php foreach ($items as $item): ?><li><?= htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8') ?></li>
<?php endforeach; ?></ul>
</main>
</body>
</html>
