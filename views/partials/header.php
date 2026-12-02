<?php
require_once __DIR__ . '/../../app/helpers.php';
require_once __DIR__ . '/../../app/auth.php';
require_once __DIR__ . '/../../app/csrf.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'Região Norte Horizonte') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('assets/css/styles.css') ?>">
</head>
<body>
<header class="site-header" id="site-header">
    <div class="container header-inner">
        <a href="<?= url('') ?>" class="logo">
            <span>Região Norte</span>
            <small>Ordem Horizonte</small>
        </a>
        <nav class="nav" id="site-nav">
            <a href="<?= url('') ?>">Início</a>
            <a href="<?= url('regiao') ?>">Região</a>
            <a href="<?= url('capitulos') ?>">Capítulos</a>
            <a href="<?= url('priorado') ?>">Priorado</a>
            <a href="<?= url('galeria') ?>">Galeria</a>
            <a href="<?= url('noticias') ?>">Notícias</a>
            <a href="<?= url('eventos') ?>">Eventos</a>
            <?php if (auth_check()): ?>
                <a href="<?= url('membro') ?>" class="btn member-cta">Área do Membro</a>
            <?php else: ?>
                <a href="<?= url('login') ?>" class="btn member-cta">Área do Membro</a>
            <?php endif; ?>
        </nav>
        <button class="hamburger" id="hamburger" aria-label="Abrir menu" aria-expanded="false" aria-controls="site-nav">
            <span></span><span></span><span></span>
        </button>
    </div>
</header>
<main>
