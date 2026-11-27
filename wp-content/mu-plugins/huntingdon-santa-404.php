<?php
/**
 * Plugin Name: Huntingdon Santa 404 page
 * Description: Shows the app-style /404.html ("Oh deer!") when WordPress can't find a page. Deployed from the
 *              GitHub repository brutus6/huntingdon-santa; delete this file to go back to the theme's 404 page.
 */
defined('ABSPATH') || exit;

add_action('template_redirect', function () {
    if (!is_404()) {
        return;
    }
    $page = ABSPATH . '404.html';
    if (!is_readable($page)) {
        return; // fall back to the theme's own 404 page
    }
    status_header(404);
    nocache_headers();
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    readfile($page);
    exit;
}, 1);
