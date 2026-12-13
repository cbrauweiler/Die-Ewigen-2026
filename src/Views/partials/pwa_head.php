<?php
/** App-Installation (PWA) + Icons – in jedem <head> nach dem viewport-Tag einbinden. */
?>
    <link rel="manifest" href="<?= url('/manifest.webmanifest') ?>">
    <meta name="theme-color" content="#0a0e1a">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= url('/assets/img/icons/icon-32.png') ?>">
    <link rel="apple-touch-icon" href="<?= url('/assets/img/icons/icon-180.png') ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Die Ewigen">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
