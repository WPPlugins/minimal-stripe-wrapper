<?php return array(
    'root' => array(
        'name' => 'webworkz/minimal-stripe-wrapper',
        'pretty_version' => '1.0.0+no-version-set',
        'version' => '1.0.0.0',
        'reference' => null,
        'type' => 'wordpress-plugin',
        'install_path' => __DIR__ . '/../../',
        'aliases' => array(),
        'dev' => true,
    ),
    'versions' => array(
        'stripe/stripe-php' => array(
            'pretty_version' => 'v16.6.1',
            'version' => '16.6.1.0',
            'reference' => '9698f0d5c3f0deb7ce6284076fe3d368837b424c',
            'type' => 'library',
            'install_path' => __DIR__ . '/../stripe/stripe-php',
            'aliases' => array(),
            'dev_requirement' => false,
        ),
        'webworkz/minimal-stripe-wrapper' => array(
            'pretty_version' => '1.0.0+no-version-set',
            'version' => '1.0.0.0',
            'reference' => null,
            'type' => 'wordpress-plugin',
            'install_path' => __DIR__ . '/../../',
            'aliases' => array(),
            'dev_requirement' => false,
        ),
    ),
);
