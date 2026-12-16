# Upgrading from 1.x to 2.0

Version 2 needs PHP 8.2 and Laravel 12 or later. The routes and the JSON they return to `<jgroup-bank-id>` are the same.

## Before you deploy

- **Completed orders are no longer logged by default.** Version 1 wrote them to `storage/logs/bankid-completions.log`. If you depend on that log, add a channel for it to `config/logging.php` and name it in `BANKID_COMPLETION_LOG_CHANNEL`.
- If you have published `config/bankid.php`, remove `logging` and the `use` of `BankIDService` from it.
- Orders that are open during the deploy have to be started again.

## Errors

`auth()`, `sign()` and `collect()` used to return `null` when something failed. They now throw (see the readme) and never return `null`, so checks for it can go. A route that lets the exception through answers with a proper error instead of an empty 200.

`BankID::cancel()` always answers 200, also when there was nothing to cancel (it used to be a 400).

Use a version of `<jgroup-bank-id>` after v1.0.32: earlier ones work, but go back to the start button without telling the user what went wrong.

## The facade and BankIDService

| 1.x | 2.0 |
| --- | --- |
| `BankID::getSessionTransaction()` | `BankID::transaction()` |
| `BankID::setSessionTransaction(null)` | `BankID::forget()` |
| `$service->setCertificatePaths($cert, $key)` | `$service = $service->withCertificate($cert, $key)` |
| `auth($ip, $text, 'simpleMarkdownV1')` | `auth($ip, $text, UserVisibleDataFormat::SimpleMarkdownV1)` |

## Responses and data

Getters have become readonly properties, and the status an enum.

| 1.x | 2.0 |
| --- | --- |
| `Service\Models\Http\CollectResponse`, `CancelResponse`, `TransactionResponse` | `Http\…` |
| `$response->getStatus() === 'complete'` | `$response->isComplete()` |
| `$response->getStatus()`, `getHintCode()`, `getQrCode()` | `$response->status`, `hintCode`, `qrCode` |
| `$response->getTransactionId()` | `$response->transaction->id` |
| `$response->getCollectResult()->getCompletionResult()->getPersonalNumber()` | `$response->completionData->user->personalNumber` |
| `$response->getCollectResult()->getCompletionResult()->getSignedText()` | `$response->completionData->digitalSignature()->userVisibleData` |
| `Service\Models\BankIDTransaction` | `Service\Transaction` |
| `$transaction->getLastCollectResponse()->getCompletionData()` | `$transaction->completionData()` |
| `$transaction->getIsAuthTransaction()` | `$transaction->isAuth()` |
| `$transaction->getOrderRef()` | `$transaction->order->orderRef` |
| `Service\Models\Status::COMPLETE` | `Enums\OrderStatus::Complete` |
| `RpApi\Models\CompletionData`, `UserData` | `Data\CompletionData`, `Data\User` |
| `new DigitalSignature(base64_decode($signature))` | `DigitalSignature::fromBase64($signature)`, whose texts are already decoded |

## RpApi

`RpApi` is gone. Use `BankIdClient` instead, and in tests `BankID::fake()` instead of a fake `RpApi` of your own.

## SignCompleted

The rule now implements `ValidationRule`. To change its message, publish the translations (`--tag=bankid-lang`) instead of overriding `message()`.
