<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\OpenApiContractValidator;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return TestResponse<Response>
     */
    protected function createTestResponse($response, $request): TestResponse
    {
        $testResponse = parent::createTestResponse($response, $request);

        if ($request->is('api/v1/*') && $request->route() !== null && $testResponse->getStatusCode() !== 500) {
            $cheminOpenApi = '/'.ltrim((string) preg_replace('#^api/v1/#', '', $request->route()->uri()), '/');
            $violations = (new OpenApiContractValidator)->validerReponseHttp(
                $request->method(),
                $cheminOpenApi,
                $testResponse,
            );

            Assert::assertSame(
                [],
                $violations,
                "Divergence au contrat openapi.yaml sur {$request->method()} {$cheminOpenApi} (HTTP {$testResponse->getStatusCode()}):\n"
                .implode("\n", $violations),
            );
        }

        return $testResponse;
    }
}
