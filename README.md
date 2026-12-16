# laravel-bank-id

Swedish BankID in Laravel: identify users and have them sign, with BankID's RP API v6.

Version 2 needs PHP 8.2 or later and Laravel 12 or 13. Coming from version 1? See [UPGRADE.md](UPGRADE.md).

## Getting started

```shell
composer require jgroup/laravel-bank-id
```

The package works against BankID's test environment right away, with the test certificate it comes with. To change the configuration, publish it (with the certificates):

```shell
php artisan vendor:publish --tag=bankid-config
```

### Production

Convert the certificate from your bank from PKCS#12 to two PEM files, and keep them where only the application can read them:

```shell
openssl pkcs12 -in certificate.p12 -out certificate.pem -clcerts -nokeys
openssl pkcs12 -in certificate.p12 -out key.pem -nocerts -nodes
```

```ini
BANKID_ENV=prod
BANKID_CERT_PATH=/path/to/certificate.pem
BANKID_CERT_KEY_PATH=/path/to/key.pem
```

## Identify a user

The `BankID` facade keeps the user's order in their session. Its responses can be returned as they are, in the shape the [`<jgroup-bank-id>` web component](https://github.com/janjoo-group/bank-id-components) expects.

```php
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Jgroup\BankID\Facades\BankID;

Route::post('/login/bankid', fn (Request $request) => BankID::auth($request->ip()));

Route::post('/login/bankid/collect', function (Request $request) {
    $response = BankID::collect();

    if (! $response->isComplete()) {
        return $response;
    }

    // The result can be used once.
    BankID::forget();

    $user = User::firstWhere('personal_number', $response->completionData->user->personalNumber);

    if ($user === null) {
        return $response->withData(['error' => 'unknown_user']);
    }

    Auth::login($user);
    $request->session()->regenerate();

    return $response;
});

Route::post('/login/bankid/cancel', fn () => BankID::cancel());
```

```html
<jgroup-bank-id
    type="auth"
    auth-url="/login/bankid"
    collect-url="/login/bankid/collect"
    cancel-url="/login/bankid/cancel"
    language="sv"
></jgroup-bank-id>
```

The browser gets the user's name and a masked personal number. The whole result is in `$response->completionData`, on the server only.

## Have a user sign

Start with `BankID::sign()` and collect as above, without calling `forget()`. When the form is submitted, the `SignCompleted` rule checks that the transaction id belongs to the user's own, completed signing of exactly that text:

```php
use Jgroup\BankID\Rules\SignCompleted;

Route::post('/agreement/sign', fn (Request $request) => BankID::sign($request->ip(), Agreement::TEXT));

Route::post('/agreement', function (Request $request) {
    $request->validate(['transactionId' => ['required', new SignCompleted(Agreement::TEXT)]]);

    $signedBy = BankID::transaction()->completionData();
    BankID::forget();

    // Store the agreement with $signedBy->signature and $signedBy->ocspResponse
});
```

## More options

```php
use Jgroup\BankID\Data\SignRequest;
use Jgroup\BankID\Enums\UserVisibleDataFormat;

BankID::start(new SignRequest(
    $request->ip(),
    '# Agreement',
    UserVisibleDataFormat::SimpleMarkdownV1,
    userNonVisibleData: hash_file('sha256', $pdf),
    requirement: ['personalNumber' => '191212121212'],
    returnUrl: route('agreement').'#nonce='.$nonce,
    returnRisk: true,
));
```

`returnUrl` is where BankID sends the user back to after a same-device order. BankID recommends it over the `redirect` in the link that opens the app (which it then ignores), because it cannot be changed on the way. Give it a nonce that belongs to the user's session and check it when they return: that is what shows that the device that completed the order is the one that started it.

With `<jgroup-bank-id>` it is optional. The component puts a `redirect` back to the page it is on in the link, adapted to browsers such as Chrome on iPhone, and carries on when the user returns.

`AuthRequest` and `SignRequest` take all of BankID's [options](https://developers.bankid.com/api-references/auth--sign/auth). Phone and payment orders are not supported.

## When something goes wrong

A failed order (the user cancelled, or it expired) is an ordinary answer: `status` is `failed` and `hintCode` says why. When an order cannot be started or collected an exception is thrown. Let it through, and it becomes a JSON response with a translated `message` for the user and an `error` code:

| Exception | When | Response |
| --- | --- | --- |
| `BankIdRequestException` | BankID rejected the request | 409 for `alreadyInProgress`, otherwise 502 |
| `BankIdUnavailableException` | BankID could not be reached or failed | 503 |
| `NoTransactionException` | There is no order to collect | 404 |

```json
{ "message": "BankID is not responding right now. Please try again later.", "error": "maintenance" }
```

`<jgroup-bank-id>` (after v1.0.32) shows this with a "try again" button: in its own words for BankID's codes, and otherwise with the `message`. Your own routes can answer in the same way, for example when a user may not sign.

If BankID is briefly unavailable while an order is open, `collect()` goes on answering with the last known state: the user may be signing at that moment.

The messages are in Swedish and English; change them with `php artisan vendor:publish --tag=bankid-lang`.

## Keeping completed orders

BankID recommends keeping the completion data for audit, and does not keep it for you. To write it to a log, set `BANKID_COMPLETION_LOG_CHANNEL` to one of the channels in `config/logging.php`. It contains personal data in plain text.

## Several certificates

```php
BankID::withCertificate($customer->certificate_path, $customer->key_path)->auth($request->ip());
```

This uses the same session. Collect and cancel with the same certificate: BankID does not let another one see the order.

`BankIdClient` is the API without the session, for when the order is kept elsewhere:

```php
use Jgroup\BankID\Client\AnimatedQrCode;
use Jgroup\BankID\Client\BankIdClient;
use Jgroup\BankID\Data\AuthRequest;

$client = BankIdClient::fromConfig('prod', $certificatePath, $keyPath);

$order = $client->auth(new AuthRequest($request->ip()));
$qrCode = AnimatedQrCode::forStartTime($order->qrStartToken, $order->qrStartSecret, $startedAt);
$status = $client->collect($order->orderRef);
```

To keep the facade but store the transaction somewhere else than in the session, bind your own `TransactionStore`.

## Testing your application

`BankID::fake()` replaces BankID, and nothing else: sessions, responses and signatures go through the real code. An order waits until the test says how it ends.

```php
public function test_a_user_can_log_in(): void
{
    $user = User::factory()->create(['personal_number' => '191212121212']);
    BankID::fake()->completeAs('191212121212', 'Tolvan Tolvansson');

    $this->postJson('/login/bankid')->assertOk();
    $this->postJson('/login/bankid/collect')->assertJsonPath('status', 'complete');

    $this->assertAuthenticatedAs($user);
}
```

`failWith('userCancel')`, `waitWith('userSign')` and `refuseWith('alreadyInProgress')` cover the other endings, and `assertStarted()`, `assertNothingStarted()` and `assertCancelled()` check what was asked of BankID. BankID is only asked every other second: travel two seconds between two collects of the same order.

The outcome is kept in the cache. In a browser test, call `BankID::fake()` in a service provider of the application under test as well, and let both use the same cache store.

With `BankIdClient` directly, use `Http::fake()`.

## Developing the package

```shell
composer test       # --exclude-group bankid-test-environment leaves out the calls to BankID
composer analyse    # Larastan, level 8
composer lint
```

Every push to `main` that changes the package for its users is released once the checks have passed. The commit messages decide the version:

| Commit | Release |
| --- | --- |
| `feat!: …`, or a `BREAKING CHANGE: …` footer | major |
| `feat: …` | minor |
| `fix: …`, `perf: …`, `build: …` | patch |
| `docs: …`, `test: …`, `ci: …`, `chore: …`, `refactor: …` | none |

Fixes for version 1 go to the `1.x` branch, which is released in the same way.
