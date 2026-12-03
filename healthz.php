<?php
// Health check for the hosting platform: fixed response, no session or database.
header('Content-Type: text/plain');
header('Cache-Control: no-store');
echo 'ok';
