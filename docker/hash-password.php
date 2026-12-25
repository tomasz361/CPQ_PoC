<?php

// Hashes SALES_PASSWORD with bcrypt. The salt comes from APP_SECRET, not chance, so that every copy of the
// app gets the same hash: Symfony signs a user out when the stored hash differs from the one at sign-in.
$salt = substr(strtr(base64_encode(hash_hmac('sha256', 'sales password salt', getenv('APP_SECRET'), true)), '+', '.'), 0, 22);
$hash = crypt(getenv('SALES_PASSWORD'), '$2y$12$'.$salt);
password_verify(getenv('SALES_PASSWORD'), $hash) || exit(1);
echo $hash;
