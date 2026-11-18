<?php

return [
    // CDP API key for the account owner's own Coinbase account. Create it with the "View"
    // permission only: the app reads balances, deposit addresses and history, and never moves funds.
    'key_name' => env('COINBASE_API_KEY_NAME'),   // organizations/{org_id}/apiKeys/{key_id}
    // ES256 (ECDSA) private key in PEM. In .env, write newlines as \n inside double quotes.
    'private_key' => env('COINBASE_API_PRIVATE_KEY'),

    // Separate key that encrypts the stored exchange keys (KeyVault). Unset: the app key is used.
    'key_file' => env('EXCHANGE_KEY_FILE'),

    'base_url' => env('COINBASE_API_BASE', 'https://api.coinbase.com'),

    // Assets shown even with a zero balance.
    'core_assets' => ['BTC', 'USDC'],

    'cache_seconds' => 30,

    // US BTC perpetual-style future on Coinbase Derivatives Exchange (0.01 BTC per contract).
    'perp_product_id' => env('COINBASE_PERP_PRODUCT', 'BIP-20DEC30-CDE'),

    // Per-side fee used until the client's own key reports their fee tier. Coinbase's futures guide:
    // "During the introductory beta period, we are only charging 0.05%".
    'default_futures_fee' => 0.0005,
];
