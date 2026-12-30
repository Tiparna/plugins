<?php declare( strict_types=1 );

// Infection reads the classes it mutates in a process without WordPress, where the quote model's parent class comes from the stubs.
require __DIR__ . '/Unit/bootstrap.php';
require \dirname( __DIR__ ) . '/vendor/php-stubs/wordpress-stubs/wordpress-stubs.php';
require \dirname( __DIR__ ) . '/vendor/php-stubs/woocommerce-stubs/woocommerce-stubs.php';
