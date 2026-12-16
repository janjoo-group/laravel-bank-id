<?php

namespace Jgroup\BankID\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Carbon;
use Jgroup\BankID\RpApi\Models\CollectRequest;
use Jgroup\BankID\RpApi\RpApi;
use Jgroup\BankID\Rules\SignCompleted;
use Jgroup\BankID\Service\BankIDService;
use JsonMapper;
use Monolog\Handler\NullHandler;

/**
 * Collects through the real RpApi, with BankID's answers queued in Guzzle's mock handler.
 */
class CollectTest extends TestCase
{
    private MockHandler $bankId;

    private BankIDService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bankId = new MockHandler;
        $this->app->instance(RpApi::class, new RpApi(
            new Client(['handler' => HandlerStack::create($this->bankId), 'base_uri' => 'https://bankid.test/']),
            new JsonMapper,
        ));
        config(['logging.channels.bankid-completions' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);

        $this->service = $this->app->make('bankid');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_finished_order_is_collected_only_once()
    {
        $this->bankId->append($this->started(), $this->complete());

        $transactionId = $this->service->sign('192.0.2.1', 'Text')->getTransactionId();
        $this->service->collect();
        Carbon::setTestNow(Carbon::now()->addSeconds(3));
        $response = $this->service->collect();

        $this->assertSame('complete', $response->getStatus());
        $this->assertSame(0, $this->bankId->count());
        $this->assertTrue((new SignCompleted('Text'))->passes('transactionId', $transactionId));
    }

    public function test_a_failed_order_is_collected_only_once()
    {
        $this->bankId->append($this->started(), $this->answer(['orderRef' => 'order-1', 'status' => 'failed', 'hintCode' => 'userCancel']));

        $this->service->sign('192.0.2.1', 'Text');
        $this->service->collect();
        Carbon::setTestNow(Carbon::now()->addSeconds(3));
        $response = $this->service->collect();

        $this->assertSame('failed', $response->getStatus());
        $this->assertSame('userCancel', $response->getHintCode());
    }

    public function test_the_order_survives_bankid_being_under_maintenance()
    {
        $this->bankId->append(
            $this->started(),
            $this->answer(['errorCode' => 'maintenance', 'details' => ''], 503),
            $this->complete(),
        );

        $this->service->sign('192.0.2.1', 'Text');
        $duringMaintenance = $this->service->collect();
        $afterwards = $this->service->collect();

        $this->assertSame('pending', $duringMaintenance->getStatus());
        $this->assertSame('outstandingTransaction', $duringMaintenance->getHintCode());
        $this->assertSame('complete', $afterwards->getStatus());
    }

    public function test_the_last_known_state_is_shown_while_bankid_cannot_be_reached()
    {
        $this->bankId->append(
            $this->started(),
            $this->answer(['orderRef' => 'order-1', 'status' => 'pending', 'hintCode' => 'userSign']),
            new ConnectException('Connection timed out', new Request('POST', 'collect')),
        );

        $this->service->sign('192.0.2.1', 'Text');
        $this->service->collect();
        Carbon::setTestNow(Carbon::now()->addSeconds(3));

        $this->assertSame('userSign', $this->service->collect()->getHintCode());
    }

    public function test_it_stops_waiting_when_the_order_is_too_old()
    {
        $this->bankId->append($this->started(), $this->answer(['errorCode' => 'maintenance', 'details' => ''], 503));

        $this->service->sign('192.0.2.1', 'Text');
        Carbon::setTestNow(Carbon::now()->addMinutes(6));

        $this->assertNull($this->service->collect());
        $this->assertNull($this->service->getSessionTransaction());
    }

    public function test_a_rejected_collect_still_ends_the_order()
    {
        $this->bankId->append($this->started(), $this->answer(['errorCode' => 'invalidParameters', 'details' => 'No such order'], 400));

        $this->service->sign('192.0.2.1', 'Text');

        $this->assertNull($this->service->collect());
        $this->assertNull($this->service->getSessionTransaction());
    }

    public function test_it_reads_the_result_of_an_identity_document_check()
    {
        $this->bankId->append($this->complete(['stepUp' => ['mrtd' => true]]));

        $response = $this->app->make(RpApi::class)->collect(new CollectRequest('order-1'));

        $this->assertTrue($response->getCompletionData()->getStepUp()->getMrtd());
    }

    private function started(): Response
    {
        return $this->answer(['orderRef' => 'order-1', 'autoStartToken' => 'auto', 'qrStartToken' => 'token', 'qrStartSecret' => 'secret']);
    }

    private function complete(array $completionData = []): Response
    {
        $text = base64_encode('Text');
        $signature = '<Signature xmlns="http://www.w3.org/2000/09/xmldsig#"><Object>'
            .'<bankIdSignedData xmlns="http://www.bankid.com/signature/v1.0.0/types">'
            ."<usrVisibleData>{$text}</usrVisibleData></bankIdSignedData></Object></Signature>";

        return $this->answer([
            'orderRef' => 'order-1',
            'status' => 'complete',
            'completionData' => array_merge([
                'user' => ['personalNumber' => '190000000000', 'name' => 'Test Person', 'givenName' => 'Test', 'surname' => 'Person'],
                'signature' => base64_encode($signature),
            ], $completionData),
        ]);
    }

    private function answer(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body));
    }
}
