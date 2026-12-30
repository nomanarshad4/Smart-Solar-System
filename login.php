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
require_once __DIR__ . '/config/env.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
init_secure_session();
$googleClientId = trim((string) env('GOOGLE_CLIENT_ID', ''));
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
                <input type="email" id="authEmail" class="form-input" required placeholder="you@example.com">
            </div>

            <div class="form-field">
                <label for="authPassword">Password</label>
                <input type="password" id="authPassword" class="form-input" required minlength="6" placeholder="At least 6 characters">
            </div>

            <button type="submit" id="authSubmitBtn" class="btn btn-soft" style="width:100%;padding:0.65rem;">
                Sign In
            </button>
        </form>

        <div class="auth-divider">or</div>

        <button type="button" id="btnGoogleSignIn" class="btn btn-soft" style="width:100%;padding:0.65rem 1rem;display:flex;align-items:center;justify-content:center;gap:0.6rem;">
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/>
                <path fill="#FBBC05" d="M5.27 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.98-3.09z"/>
                <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
            </svg>
            <span>Sign in with Google</span>
        </button>

        <div style="text-align:center;font-size:0.8rem;color:var(--text-muted);">
            <a href="index.php" style="color:var(--grid);text-decoration:none;font-weight:600;display:inline-block;margin-top:0.2rem;">&larr; Return to Home Overview</a>
        </div>
    </section>
</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"
        integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo="
        crossorigin="anonymous"></script>
<?php if ($googleClientId !== ''): ?>
<script src="https://accounts.google.com/gsi/client" async defer></script>
<?php endif; ?>
<script>
(function ($) {
    'use strict';

    const googleClientId = <?php echo json_encode($googleClientId, JSON_UNESCAPED_SLASHES); ?>;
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

        function submitGoogleAuth(payload) {
            $('#btnGoogleSignIn').prop('disabled', true);
            sendAuth(payload)
                .done((res) => {
                    showAuthAlert('Success', res.message || 'Signed in with Google!', false);
                    window.setTimeout(() => { window.location.href = 'index.php'; }, 350);
                })
                .fail((xhr) => {
                    const msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Google authentication failed.';
                    showAuthAlert('Unable to Sign In', msg, true);
                })
                .always(() => {
                    $('#btnGoogleSignIn').prop('disabled', false);
                });
        }

        function handleGoogleCredential(response) {
            if (!response || !response.credential) {
                showAuthAlert('Google Sign-In Failed', 'No credential received from Google.', true);
                return;
            }
            submitGoogleAuth({ action: 'google', credential: response.credential });
        }

        let googleTokenClient = null;

        $('#btnGoogleSignIn').on('click', function () {
            if (!googleClientId) {
                showAuthAlert('Google Sign-In Not Configured', 'Add GOOGLE_CLIENT_ID to your environment variables to enable Google Sign-In.', true);
                return;
            }
            if (window.google && window.google.accounts && window.google.accounts.oauth2) {
                if (!googleTokenClient) {
                    googleTokenClient = window.google.accounts.oauth2.initTokenClient({
                        client_id: googleClientId,
                        scope: 'openid email profile',
                        callback: (tokenResponse) => {
                            if (tokenResponse && tokenResponse.access_token) {
                                submitGoogleAuth({ action: 'google', access_token: tokenResponse.access_token });
                            } else if (tokenResponse && tokenResponse.error && tokenResponse.error !== 'access_denied') {
                                showAuthAlert('Google Sign-In Failed', 'Google sign-in could not be completed.', true);
                            }
                        }
                    });
                }
                googleTokenClient.requestAccessToken({ prompt: 'select_account' });
            } else if (window.google && window.google.accounts && window.google.accounts.id) {
                window.google.accounts.id.initialize({
                    client_id: googleClientId,
                    callback: handleGoogleCredential
                });
                window.google.accounts.id.prompt();
            } else {
                showAuthAlert('Google Sign-In Loading', 'Google Sign-In script is still loading. Please try again in a moment.', true);
            }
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

