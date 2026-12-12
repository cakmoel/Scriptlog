<?php

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Builds the HTML body for the dispatcher-unavailable service error page.
 *
 * This is used when the application bootstrap cannot initialize the request
 * dispatcher (for example: database connection failed, schema missing, or the
 * configured table prefix does not match an initialized database). The page is
 * self-contained on purpose: it must not depend on the database, theme
 * renderer, or other bootstrapped services that may be unavailable.
 *
 * @category Utility
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0.0
 * @since    2026
 * @return string Complete HTML document.
 */
function scriptlog_dispatcher_unavailable_html()
{
    $title = 'Service unavailable';
    $heading = 'Service temporarily unavailable';
    $message = 'The application could not finish starting because its request dispatcher was not initialized.';
    $details = 'This usually means the configured database connection, table prefix, or database schema is missing or does not match this installation.';
    $stepsHeading = 'What to check';
    $steps = array(
        'Confirm <code>config.php</code> and <code>.env</code> point to the correct database and table prefix.',
        'Confirm the database contains the Scriptlog tables for that prefix (for example <code>tbl_settings</code>, <code>tbl_themes</code>, <code>tbl_users</code>).',
        'If this is a new or restored install, run the installer or import the matching database schema/data before serving traffic.',
        'After fixing the configuration, reload this page.',
    );

    $stepsHtml = '';
    foreach ($steps as $step) {
        $stepsHtml .= '        <li>' . $step . '</li>' . "\n";
    }

    return '<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>' . $title . '</title>
  <style>
    :root { color-scheme: light; }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
      line-height: 1.6;
      color: #1f2937;
      background: linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
    }
    main {
      width: 100%;
      max-width: 760px;
      background: #ffffff;
      border: 1px solid #dbe3ee;
      border-radius: 16px;
      padding: 32px;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
    }
    .status {
      display: inline-block;
      margin: 0 0 12px;
      padding: 4px 10px;
      border-radius: 999px;
      font-size: 0.875rem;
      font-weight: 700;
      letter-spacing: 0.02em;
      color: #92400e;
      background: #fef3c7;
      border: 1px solid #fcd34d;
    }
    h1 {
      margin: 0 0 12px;
      font-size: 2rem;
      line-height: 1.2;
      color: #111827;
    }
    p { margin: 0 0 16px; }
    .details {
      color: #374151;
    }
    h2 {
      margin: 24px 0 10px;
      font-size: 1.1rem;
      color: #111827;
    }
    ul {
      margin: 0;
      padding-left: 20px;
      color: #374151;
    }
    li + li { margin-top: 10px; }
    code {
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
      font-size: 0.95em;
      background: #f3f4f6;
      padding: 1px 5px;
      border-radius: 4px;
    }
    .footer {
      margin-top: 24px;
      padding-top: 16px;
      border-top: 1px solid #e5e7eb;
      font-size: 0.95rem;
      color: #4b5563;
    }
    @media (max-width: 640px) {
      main { padding: 24px; }
      h1 { font-size: 1.7rem; }
    }
    @media (prefers-reduced-motion: reduce) {
      * { scroll-behavior: auto; }
    }
  </style>
</head>
<body>
  <main role="main" aria-labelledby="service-unavailable-title">
    <p class="status" aria-label="HTTP status 503">503 Service Unavailable</p>
    <h1 id="service-unavailable-title">' . $heading . '</h1>
    <p>' . $message . '</p>
    <p class="details">' . $details . '</p>
    <h2>' . $stepsHeading . '</h2>
    <ul>
' . $stepsHtml . '    </ul>
    <p class="footer">If you are the site administrator, check the application error log for the underlying database or configuration error.</p>
  </main>
</body>
</html>';
}

/**
 * Sends the dispatcher-unavailable 503 response.
 *
 * The response is intentionally plain/self-contained and safe to emit before
 * normal theme rendering is available. Headers are only sent when the response
 * has not already started.
 *
 * @category Utility
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0.0
 * @since    2026
 * @return void
 */
function scriptlog_render_dispatcher_unavailable()
{
    if (!headers_sent()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Retry-After: 300');
    }

    echo scriptlog_dispatcher_unavailable_html();
}
