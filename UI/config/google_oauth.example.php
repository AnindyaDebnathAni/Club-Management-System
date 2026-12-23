<?php
// Copy this file to UI/config/google_oauth.php and fill in your Google Cloud OAuth 2.0 credentials.
// UI/config/google_oauth.php is ignored by .gitignore so secrets are never committed.

return [
    'client_id'     => 'YOUR_GOOGLE_CLIENT_ID.apps.googleusercontent.com',
    'client_secret' => 'YOUR_GOOGLE_CLIENT_SECRET',
    'redirect_uri'  => 'http://127.0.0.1:8000/UI/google_callback.php',
];
