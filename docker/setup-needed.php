<?php

// Shown on Vercel in place of the app until its settings are complete. Never shows a setting's value.
http_response_code(503);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo "Downlight quotes isn't set up yet.\n\n", getenv('PROBLEM'), "\n\nChange it in the Vercel project, then redeploy.\n";
