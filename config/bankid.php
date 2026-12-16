<?php

/**
 * @see https://developers.bankid.com/getting-started/environments
 */
return [

    /**
     * Which of the environments below to use: 'test' or 'prod'.
     */
    'use_environment' => env('BANKID_ENV', 'test'),

    /**
     * The session key the user's current transaction is kept under.
     */
    'transaction_session_key' => 'bankid_transaction',

    'environments' => [
        'prod' => [
            'url' => 'https://appapi2.bankid.com/rp/v6.0',
            'cert_path' => env('BANKID_CERT_PATH'),
            'cert_key_path' => env('BANKID_CERT_KEY_PATH'),
            'ca_cert_path' => __DIR__.'/../bankid_certificates/appapi2.prod.ca.crt',
        ],
        'test' => [
            'url' => 'https://appapi2.test.bankid.com/rp/v6.0',
            'cert_path' => __DIR__.'/../bankid_certificates/appapi2.test.pem',
            'cert_key_path' => __DIR__.'/../bankid_certificates/appapi2.test.key.pem',
            'ca_cert_path' => __DIR__.'/../bankid_certificates/appapi2.test.ca.crt',
        ],
    ],

    /**
     * Timeouts for calls to BankID, in seconds.
     */
    'timeout' => (int) env('BANKID_TIMEOUT', 10),

    'connect_timeout' => (int) env('BANKID_CONNECT_TIMEOUT', 5),

    /**
     * A channel in config/logging.php that completed orders are written to, or null to write them
     * nowhere. BankID recommends keeping them for audit. They contain personal data in plain text
     * (name, personal number and signature), so protect the channel accordingly.
     */
    'completion_log_channel' => env('BANKID_COMPLETION_LOG_CHANNEL'),
];
