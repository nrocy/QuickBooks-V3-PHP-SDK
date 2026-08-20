<?php

use PHPUnit\Framework\TestCase;
use QuickBooksOnline\API\Core\CoreConstants;
use QuickBooksOnline\API\Core\HttpClients\RequestParameters;
use QuickBooksOnline\API\DataService\DataService;
use QuickBooksOnline\API\Exception\IdsException;

class RequestIDCapturingRestHandler
{
    public $requestParameters;

    public function sendRequest($requestParameters, $requestBody, $specifiedRequestUri, $throwExceptionOnError)
    {
        $this->requestParameters = $requestParameters;
        return array(200, '');
    }

    public function getFaultHandler()
    {
        return new stdClass();
    }
}

class RequestIDDataService extends DataService
{
    public $capturingRestHandler;

    public function __construct()
    {
        $this->capturingRestHandler = new RequestIDCapturingRestHandler();
    }

    protected function initPostRequest($entity, $uri)
    {
        return new RequestParameters($uri, 'POST', CoreConstants::CONTENTTYPE_APPLICATIONXML, null);
    }

    protected function getRestHandler()
    {
        return $this->capturingRestHandler;
    }
}

class DataServiceRequestIDTest extends TestCase
{
    public function testSetterIsFluentAndValidatesRequestID()
    {
        $dataService = new RequestIDDataService();

        static::assertSame($dataService, $dataService->setRequestID('request-123'));
        static::assertSame($dataService, $dataService->setRequestID(str_repeat('a', 50)));

        foreach (array('', str_repeat('a', 51), null, array()) as $invalidRequestID) {
            try {
                $dataService->setRequestID($invalidRequestID);
                static::fail('Expected an invalid request ID to be rejected.');
            } catch (IdsException $exception) {
                static::assertSame(
                    'Request ID must be a non-empty string no longer than 50 characters.',
                    $exception->getMessage()
                );
            }
        }

        static::assertSame(
            'company/123/invoice',
            $this->invokeRequest($dataService, DataService::ADD, 'company/123/invoice')
        );
    }

    public function testRequestIDIsAppendedToAddUpdateAndVoidOperations()
    {
        $dataService = new RequestIDDataService();

        static::assertSame(
            'company/123/invoice?requestid=request+123',
            $this->sendWrite($dataService, DataService::ADD, 'company/123/invoice', 'request 123')
        );
        static::assertSame(
            'company/123/invoice?operation=update&requestid=request-456',
            $this->sendWrite($dataService, DataService::UPDATE, 'company/123/invoice?operation=update', 'request-456')
        );
        static::assertSame(
            'company/123/invoice?operation=void&requestid=request-789',
            $this->sendWrite($dataService, DataService::VOID, 'company/123/invoice?operation=void', 'request-789')
        );
    }

    public function testRequestIDIsAppendedToSendEmailWithAndWithoutAnAddress()
    {
        $dataService = new RequestIDDataService();

        static::assertSame(
            'company/123/invoice/1/send?requestid=request-123',
            $this->sendWrite($dataService, DataService::SENDEMAIL, 'company/123/invoice/1/send', 'request-123')
        );
        static::assertSame(
            'company/123/invoice/1/send?sendTo=accounts%2Btest%40example.com&requestid=request-456',
            $this->sendWrite(
                $dataService,
                DataService::SENDEMAIL,
                'company/123/invoice/1/send',
                'request-456',
                'accounts+test@example.com'
            )
        );
    }

    public function testRequestIDIsConsumedByOneSupportedWrite()
    {
        $dataService = new RequestIDDataService();
        $dataService->setRequestID('request-123');

        static::assertSame(
            'company/123/invoice?requestid=request-123',
            $this->invokeRequest($dataService, DataService::ADD, 'company/123/invoice')
        );
        static::assertSame(
            'company/123/invoice',
            $this->invokeRequest($dataService, DataService::ADD, 'company/123/invoice')
        );
    }

    public function testDeleteDoesNotApplyOrConsumeRequestID()
    {
        $dataService = new RequestIDDataService();
        $dataService->setRequestID('request-123');

        static::assertSame(
            'company/123/invoice?operation=delete',
            $this->invokeRequest($dataService, DataService::DELETE, 'company/123/invoice?operation=delete')
        );
        static::assertSame(
            'company/123/invoice?requestid=request-123',
            $this->invokeRequest($dataService, DataService::ADD, 'company/123/invoice')
        );
    }

    private function sendWrite($dataService, $operation, $uri, $requestID, $email = null)
    {
        $dataService->setRequestID($requestID);
        return $this->invokeRequest($dataService, $operation, $uri, $email);
    }

    private function invokeRequest($dataService, $operation, $uri, $email = null)
    {
        $method = new ReflectionMethod(DataService::class, 'sendRequestParseResponseBodyAndHandleHttpError');
        $method->setAccessible(true);
        $method->invoke($dataService, new stdClass(), $uri, '', $operation, null, $email);

        return $dataService->capturingRestHandler->requestParameters->ResourceUri;
    }
}
