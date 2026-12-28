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
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wght@400;500;600;700;800;900&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        (function () {
            try {
                var t = localStorage.getItem('voltgrid_theme');
                if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="assets/css/style.css?v=kpr4">
</head>
<body>

<div class="solar-bg-stage no-print" id="solarBgStage" aria-hidden="true">
    <div class="solar-bg-photo"></div>
    <div class="solar-bg-scrim"></div>
    <canvas id="solarBgCanvas"></canvas>
</div>

<main class="auth-page" style="position:relative;z-index:10;">
    <section class="auth-card" aria-label="VoltGrid Account Access">
        <div style="display:flex;align-items:center;gap:0.75rem;">
            <span class="vg-solar-logo" aria-hidden="true">
                <svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <g stroke="#C4F52C" stroke-width="1.75" stroke-linecap="round">
                        <line x1="20" y1="5.2" x2="20" y2="8.2"/>
                        <line x1="11.2" y1="8.8" x2="13.3" y2="10.9"/>
                        <line x1="28.8" y1="8.8" x2="26.7" y2="10.9"/>
                        <line x1="7.4" y1="16.4" x2="10.2" y2="16.4"/>
                        <line x1="29.8" y1="16.4" x2="32.6" y2="16.4"/>
                    </g>
                    <path d="M13 18.8C13 14.934 16.134 11.8 20 11.8C23.866 11.8 27 14.934 27 18.8" fill="#C4F52C" fill-opacity="0.22" stroke="#C4F52C" stroke-width="1.75" stroke-linecap="round"/>
                    <path d="M10.5 21.5H29.5L32.8 31.2C33.05 31.95 32.49 32.7 31.7 32.7H8.3C7.51 32.7 6.95 31.95 7.2 31.2L10.5 21.5Z" fill="#C4F52C" fill-opacity="0.16" stroke="#C4F52C" stroke-width="1.65" stroke-linejoin="round"/>
                    <line x1="8.9" y1="27.1" x2="31.1" y2="27.1" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                    <line x1="16.3" y1="21.5" x2="14.7" y2="32.7" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                    <line x1="23.7" y1="21.5" x2="25.3" y2="32.7" stroke="#C4F52C" stroke-width="1.25" stroke-opacity="0.85"/>
                    <path d="M21.2 14.2L16.8 20.6H20.1L18.9 25.8L23.4 19.2H20.2L21.2 14.2Z" fill="#FFFFFF" stroke="#0D160F" stroke-width="0.65" stroke-linejoin="round"/>
                </svg>
            </span>
            <div>
                <h1 class="sl-brand-name" style="font-size:1.1rem;line-height:1.15;">VOLTGRID</h1>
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
<script src="assets/js/solar_bg.js"></script>
</body>
</html>

