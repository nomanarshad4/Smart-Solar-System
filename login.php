<?php
/**
 * =============================================================================
 * VoltGrid — Clean Sign In, Register & 1-Click Demo Access
 * File: /login.php
 * =============================================================================
 * Uses PHP `password_hash()` / `password_verify()`, hardened sessions, CSRF
 * tokens, and a 1-click "Continue as Demo User" button for instant evaluation.
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/api/security.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
init_secure_session();
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — VoltGrid Smart Solar Home</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        (function () {
            try {
                var t = localStorage.getItem('voltgrid_theme');
                if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<main class="auth-page">
    <section class="auth-card" aria-label="VoltGrid Account Access">
        <div style="display:flex;align-items:center;gap:0.75rem;">
            <span class="brand-badge">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                    <polyline points="13 2 4 14 12 14 11 22 20 10 12 10 13 2"></polyline>
                </svg>
            </span>
            <div>
                <h1 style="font-size:1.25rem;font-weight:700;line-height:1.2;">VoltGrid</h1>
                <p style="font-size:0.82rem;color:var(--text-muted);">Smart Solar Home Energy Manager</p>
            </div>
        </div>

        <div id="authAlert" class="notice-banner hidden" role="alert">
            <div>
                <strong id="authAlertTitle">Notice</strong>
                <p id="authAlertMsg"></p>
            </div>
        </div>

        <!-- 1-Click Instant Demo Access for Teachers & Evaluators -->
        <button type="button" id="btnDemoUser" class="btn btn-primary" style="width:100%;padding:0.7rem 1rem;">
            Continue as Demo User (1-Click Instant Access)
        </button>

        <div class="auth-divider">or sign in with your account</div>

        <!-- Sign In / Register Switcher -->
        <div class="auth-tabs" role="tablist">
            <button type="button" id="tabLogin" class="auth-tab active" role="tab" aria-selected="true">Sign In</button>
            <button type="button" id="tabRegister" class="auth-tab" role="tab" aria-selected="false">Create Account</button>
        </div>

        <form id="authForm" style="display:flex;flex-direction:column;gap:0.9rem;">
            <div id="nameFieldWrap" class="form-field hidden">
                <label for="authFullName">Full Name</label>
                <input type="text" id="authFullName" class="form-input" maxlength="100" placeholder="e.g., Khuzaima Zulfiqar">
            </div>

            <div class="form-field">
                <label for="authEmail">Email Address</label>
                <input type="email" id="authEmail" class="form-input" required placeholder="demo@voltgrid.pk">
            </div>

            <div class="form-field">
                <label for="authPassword">Password</label>
                <input type="password" id="authPassword" class="form-input" required minlength="6" placeholder="At least 6 characters">
            </div>

            <button type="submit" id="authSubmitBtn" class="btn btn-soft" style="width:100%;padding:0.65rem;">
                Sign In
            </button>
        </form>

        <div style="text-align:center;font-size:0.8rem;color:var(--text-muted);">
            Demo credentials: <span class="mono">demo@voltgrid.pk</span> / <span class="mono">demo1234</span><br>
            <a href="index.php" style="color:var(--grid);text-decoration:none;font-weight:600;display:inline-block;margin-top:0.4rem;">&larr; Return to Home Overview</a>
        </div>
    </section>
</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"
        integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo="
        crossorigin="anonymous"></script>
<script>
(function ($) {
    'use strict';

    let mode = 'login';
    let csrfToken = '';

    function showAuthAlert(title, msg, isErr) {
        $('#authAlertTitle').text(title);
        $('#authAlertMsg').text(msg);
        $('#authAlert').toggleClass('notice-error', !!isErr).toggleClass('notice-success', !isErr).removeClass('hidden');
    }

    function sendAuth(payload) {
        return $.ajax({
            url: 'api/auth.php',
            method: 'POST',
            contentType: 'application/json; charset=utf-8',
            dataType: 'json',
            headers: { 'X-CSRF-Token': csrfToken },
            data: JSON.stringify(payload)
        });
    }

    $(function () {
        $.getJSON('api/csrf.php').done((res) => {
            if (res && res.ok) csrfToken = res.csrf_token;
        });

        $('#tabLogin').on('click', function () {
            mode = 'login';
            $(this).addClass('active').attr('aria-selected', 'true');
            $('#tabRegister').removeClass('active').attr('aria-selected', 'false');
            $('#nameFieldWrap').addClass('hidden');
            $('#authFullName').prop('required', false);
            $('#authSubmitBtn').text('Sign In');
        });

        $('#tabRegister').on('click', function () {
            mode = 'register';
            $(this).addClass('active').attr('aria-selected', 'true');
            $('#tabLogin').removeClass('active').attr('aria-selected', 'false');
            $('#nameFieldWrap').removeClass('hidden');
            $('#authFullName').prop('required', true);
            $('#authSubmitBtn').text('Create Account');
        });

        $('#btnDemoUser').on('click', function () {
            $(this).prop('disabled', true).text('Signing in...');
            sendAuth({ action: 'demo' })
                .done(() => { window.location.href = 'index.php'; })
                .fail(() => {
                    showAuthAlert('Error', 'Could not start demo session. Ensure PHP is running.', true);
                    $('#btnDemoUser').prop('disabled', false).text('Continue as Demo User (1-Click Instant Access)');
                });
        });

        $('#authForm').on('submit', function (e) {
            e.preventDefault();
            const payload = {
                action: mode,
                full_name: String($('#authFullName').val() || '').trim(),
                email: String($('#authEmail').val() || '').trim(),
                password: String($('#authPassword').val() || '')
            };

            $('#authSubmitBtn').prop('disabled', true);
            sendAuth(payload)
                .done((res) => {
                    showAuthAlert('Success', res.message || 'Signed in!', false);
                    window.setTimeout(() => { window.location.href = 'index.php'; }, 350);
                })
                .fail((xhr) => {
                    const msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Authentication failed.';
                    showAuthAlert('Unable to Sign In', msg, true);
                })
                .always(() => {
                    $('#authSubmitBtn').prop('disabled', false);
                });
        });
    });
})(jQuery);
</script>
</body>
</html>

