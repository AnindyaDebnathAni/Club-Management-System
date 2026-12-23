# Google OAuth 2.0 Setup Guide (for `UI/login.php`)

This login page includes a real server-side **Google OpenID Connect / OAuth 2.0** flow (`RS256` signature verification using PHP's native `openssl_verify()`).

## Step 1 — Create OAuth Credentials in Google Cloud Console
1. Open [Google Cloud Console](https://console.cloud.google.com/) and create/select a project.
2. Go to **APIs & Services → OAuth consent screen**:
   - Choose **External** (or **Internal** if using a Google Workspace university org).
   - Add your app name: `University Club Management Portal`.
   - Add scopes: `openid`, `email`, `profile`.
   - While in Testing mode, add your test Google email addresses under **Test users**.
3. Go to **APIs & Services → Credentials → Create Credentials → OAuth client ID**:
   - Application type: **Web application**.
   - **Authorized JavaScript origins:** `http://127.0.0.1:8000`
   - **Authorized redirect URIs:** `http://127.0.0.1:8000/UI/google_callback.php`
   - Copy the generated **Client ID** and **Client Secret**.

## Step 2 — Configure Locally (Do NOT commit secrets!)
```bash
cp "UI/config/google_oauth.example.php" "UI/config/google_oauth.php"
```
Edit `UI/config/google_oauth.php` and paste your real `client_id`, `client_secret`, and `redirect_uri`:
```php
<?php
return [
    'client_id'     => '123456789-abc.apps.googleusercontent.com',
    'client_secret' => 'GOCSPX-your-real-secret',
    'redirect_uri'  => 'http://127.0.0.1:8000/UI/google_callback.php',
];
```
*(Alternatively, set environment variables `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI`.)*

## Step 3 — Important Account Matching Rule
Google sign-in matches the verified Google email address strictly against **existing accounts** in the `Person` table (`WHERE LOWER(email) = LOWER(?)`). It **never** auto-creates accounts or grants OCA privileges. Make sure any Google email you test with already exists in `Person.email`.

## Note on PHP `cURL` Extension
`ui_http_request()` uses `cURL` automatically if installed (`php-curl`), or falls back cleanly to PHP's native TLS streams (`verify_peer => true`). Both work with Google's OAuth endpoints.
