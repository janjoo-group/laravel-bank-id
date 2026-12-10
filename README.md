# laravel-bank-id

A package for integrating Swedish BankID in your Laravel applications.

The source code is based on the [sample application provided by BankID](https://github.com/BankID/SampleCode) which is written in Java using Spring.

Version 2 supports Laravel 11, 12 and 13 on PHP 8.2 or later.

## Getting started

Start by installing the package using Composer.

`composer require jgroup/laravel-bank-id`

Publish config and certificates (test certificates and production ca root certificate) by running:

`php artisan vendor:publish --provider="Jgroup\BankID\BankIDServiceProvider"`

## Production Certificate

Convert your production certificate from PKCS_12 format to two PEM files, ready to be used by running:

`openssl pkcs12 -in /path/to/certificate.p12 -passin pass:password_for_certificate_p12 -out /destination/folder/certificate.pem -clcerts -nokeys`

`openssl pkcs12 -in /path/to/certificate.p12 -passin pass:password_for_certificate_p12 -out /destination/folder/key.pem -nocerts -nodes`

## Quick auth example

```php
// routes/web.php

<?php

use App\Models\User;
use Illuminate\Http\Response;
use Jgroup\BankID\Facades\BankID;
use Illuminate\Support\Facades\Route;

Route::post('/auth/bankid', function(Request $request) {
    return BankID::auth(
        $request->getClientIp(),
        'Text to display to the user'
    );
});

Route::post('/auth/bankid/collect', function(Request $request) {
    $response = BankID::collect();

    if ($response->getStatus() === 'complete') {
        $personalNumber = $response->getCollectResult()
            ->getCompletionResult()
            ->getPersonalNumber();

        $user = User::where('pnr', $personalNumber)->firstOrFail();

        // clear session transaction when completed
        BankID::setSessionTransaction(null);

        Auth::login($user);
    }

    return $response;
});
```

## Quick sign example

```php
// routes/web.php

<?php

use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Jgroup\BankID\Facades\BankID;
use Jgroup\BankID\Rules\SignCompleted;
use Illuminate\Support\Facades\Route;

const SIGN_TEXT = 'Text to sign';

Route::post('/bankid/collect', function(Request $request) {
    return BankID::collect();
});

Route::post('/submit-form/sign', function(Request $request) {
    return BankID::sign(
        $request->getClientIp(),
        SIGN_TEXT
    );
});

Route::post('/submit-form', function(Request $request) {

    $request->validate([
        // transactionId should be sent along with the form data
        'transactionId' => [
            new SignCompleted(SIGN_TEXT)
        ],
        // your validation rules
    ]);

    // logic for handling form submission

    // clear session transaction if submission was processed successfully
    BankID::setSessionTransaction(null);
});

```

## Front-end

We've also developed a web component that works really well with this package and makes it easy to integrate BankID on websites.

[Component README](https://github.com/janjoo-group/bank-id-components/tree/main/src/components/jgroup-bank-id)

Example usage:

```html
<script type="module" src="https://cdn.jsdelivr.net/gh/janjoo-group/bank-id-components@latest/dist/jgroup-bank-id-components/jgroup-bank-id-components.esm.js"></script>

<!-- this will render a button that will start the configured process, qr generation etc. -->
<jgroup-bank-id
    type="auth"
    auth-url="BANKID_AUTH_START_URL"
    collect-url="BANKID_AUTH_COLLECT_URL"
    cancel-url="BANKID_CANCEL_URL"
    language="sv"
    dark-theme="true"
/>
```

You can see it in action here: 
[https://app.pejly.com/login](https://app.pejly.com/login)

## Stateless client

`BankIdClient` talks to the RP API without keeping any state, so one application can use several relying-party certificates (for example one per customer). It throws instead of returning `null`:

```php
use Jgroup\BankID\Client\AnimatedQrCode;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Client\Exceptions\BankIdRequestException;
use Jgroup\BankID\Client\Exceptions\BankIdUnavailableException;
use Jgroup\BankID\RpApi\Models\AuthRequest;

$client = BankIdClient::fromConfig('prod', '/path/to/customer/cert.pem', '/path/to/customer/key.pem');

try {
    $transaction = $client->auth(new AuthRequest($request->ip()));
} catch (BankIdRequestException $exception) {
    // BankID rejected the request: $exception->errorCode is e.g. "alreadyInProgress"
} catch (BankIdUnavailableException $exception) {
    // BankID is unreachable or under maintenance; try again later
}

// Keep orderRef, qrStartToken, qrStartSecret and the start time wherever suits you, then:
$qrData = AnimatedQrCode::forStartTime($transaction->getQrStartToken(), $transaction->getQrStartSecret(), $startedAt);
$status = $client->collect($transaction->getOrderRef());
```

`BankIDService` and the `BankID` facade work as in version 1 and use this client underneath.

## Upgrading from 1.x

- Requires PHP 8.2+ and Laravel 11, 12 or 13. HTTP calls go through Laravel's HTTP client, so `Http::fake()` works in your tests.
- `RpApi` is now built on `BankIdClient` and takes it in its constructor. Its methods still return `null` (or `false` for `cancel`) on failure; `RpApi::getLastError()` now tells you why, including BankID's `errorCode`.
- `BankIDService` takes a `TransactionStore` instead of the session. The default `SessionTransactionStore` keeps the transaction in the session as before; bind your own `TransactionStore` to keep it elsewhere. `getSessionTransaction()`/`setSessionTransaction()` still work.
- Completed transactions are still logged to the `bankid-completions` channel by default. Set `BANKID_LOG_COMPLETIONS=false` to turn this off; the log contains personal data.
- Fixed: `sign()` ignored the `$requirement` argument.

