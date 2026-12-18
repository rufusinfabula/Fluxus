<?php
$pageTitle = $pageTitle ?? FM_APP_NAME;
$fmWebBase = rtrim(FM_WEB_BASE, '/');
?><!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= fmH($pageTitle) ?> — <?= fmH(FM_APP_NAME) ?></title>
<link rel="icon" type="image/png" sizes="32x32" href="<?= $fmWebBase ?>/icons/fluxus-32.png">
<link rel="icon" type="image/png" sizes="64x64" href="<?= $fmWebBase ?>/icons/fluxus-64.png">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $fmWebBase ?>/icons/fluxus-180.png">
<?php // Dipendenze servite da Fluxus, non da CDN: vedi head.php. ?>
<link rel="stylesheet" href="<?= $fmWebBase ?>/assets/vendor/uikit-3.21.6.min.css">
<link rel="stylesheet" href="<?= $fmWebBase ?>/assets/style.css">
</head>
<body class="ed-body">
<?php // Gli editor della forma d'onda hanno la loro grafica scura, uguale in
      // tutti i temi: niente selettore del tema nella barra. ?>
<?php $fmSenzaTema = true; ?>
<div style="position:sticky;top:0;z-index:980">
<?php include __DIR__ . '/nav.php'; ?>
</div>
<div class="ed-container">
