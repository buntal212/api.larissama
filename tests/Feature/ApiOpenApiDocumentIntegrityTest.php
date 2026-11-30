<?php

namespace Tests\Feature;

use LogicException;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class ApiOpenApiDocumentIntegrityTest extends TestCase
{
    public function test_document_has_unique_operations_responses_and_resolvable_local_references(): void
    {
        $document = Yaml::parseFile(base_path('docs/api/openapi.yaml'));
        if (! is_array($document) || ! is_array($document['paths'] ?? null)) {
            throw new LogicException('OpenAPI must contain a paths mapping for document integrity.');
        }

        $operationIds = [];
        $operationCount = 0;
        foreach ($document['paths'] as $path => $pathItem) {
            if (! is_array($pathItem)) {
                continue;
            }

            foreach (['get', 'post', 'put', 'patch', 'delete', 'options', 'head', 'trace'] as $method) {
                $operation = $pathItem[$method] ?? null;
                if (! is_array($operation)) {
                    continue;
                }

                $operationCount++;
                $operationId = $operation['operationId'] ?? null;
                $this->assertIsString($operationId, "OpenAPI {$method} {$path} must have an operationId.");
                $this->assertNotSame('', $operationId, "OpenAPI {$method} {$path} must have a non-empty operationId.");
                $operationIds[$operationId][] = strtoupper($method).' '.$path;

                $this->assertIsArray($operation['responses'] ?? null, "OpenAPI {$method} {$path} must declare responses.");
                $this->assertNotEmpty($operation['responses'], "OpenAPI {$method} {$path} must declare at least one response.");
            }
        }

        $duplicates = array_filter($operationIds, static fn (array $locations): bool => count($locations) > 1);
        $this->assertSame([], $duplicates, 'OpenAPI operationId values must be unique across the document.');
        $this->assertSame(68, $operationCount, 'The contract includes UDEV referral and billing, package catalog, legacy sync, trial activation, owner profile, logo, report, menu image, and temuka agreement operations.');
        $this->assertArrayHasKey('uploadMenuGambar', $operationIds);
        $this->assertArrayHasKey('deleteMenuGambar', $operationIds);
        $this->assertArrayHasKey('getWarungTemukaAgreement', $operationIds);
        $this->assertArrayHasKey('grantWarungTemukaAgreement', $operationIds);
        $this->assertArrayHasKey('revokeWarungTemukaAgreement', $operationIds);
        $this->assertArrayHasKey('searchS2SCatalog', $operationIds);
        $this->assertArrayHasKey('resyncAllWarungUdevCustomerSync', $operationIds);
        $this->assertArrayHasKey('getSubscriptionMonitoring', $operationIds);
        $this->assertArrayHasKey('manualResyncSubscription', $operationIds);
        $this->assertArrayHasKey('previewUdevSubscriptionFee', $operationIds);
        $this->assertArrayHasKey('listSubscriptionPaymentMethods', $operationIds);
        $this->assertArrayHasKey('listUdevSubscriptionPlans', $operationIds);
        $this->assertArrayHasKey('updatePembelian', $operationIds);
        $this->assertArrayHasKey('cancelPembelian', $operationIds);
        $this->assertArrayHasKey('updatePenjualan', $operationIds);
        $this->assertArrayHasKey('cancelPenjualan', $operationIds);
        $this->assertArrayHasKey('createPenjualanRetur', $operationIds);
        $this->assertArrayHasKey('payPenjualan', $operationIds);
        $this->assertArrayHasKey('previewUdevSubscriptionInvoice', $operationIds);
        $this->assertArrayHasKey('createUdevSubscriptionInvoice', $operationIds);
        $this->assertArrayHasKey('startUdevSubscriptionCheckout', $operationIds);
        $this->assertArrayHasKey('validateUdevSubscriptionReferral', $operationIds);
        $this->assertArrayHasKey('attachUdevSubscriptionReferral', $operationIds);

        $references = $this->collectReferences($document);
        $localReferences = array_filter(
            $references,
            static fn (string $reference): bool => str_starts_with($reference, '#/'),
        );
        $this->assertNotEmpty($localReferences, 'The OpenAPI document must contain local component references.');

        $unresolvedReferences = array_filter(
            $localReferences,
            fn (string $reference): bool => ! $this->resolvesLocalJsonPointer($document, $reference),
        );
        $this->assertSame([], $unresolvedReferences, 'Every local OpenAPI JSON Pointer reference must resolve.');
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return list<string>
     */
    private function collectReferences(array $value): array
    {
        $references = [];
        foreach ($value as $key => $child) {
            if ($key === '$ref' && is_string($child)) {
                $references[] = $child;
            } elseif (is_array($child)) {
                $references = [...$references, ...$this->collectReferences($child)];
            }
        }

        return $references;
    }

    /**
     * @param  array<array-key, mixed>  $document
     */
    private function resolvesLocalJsonPointer(array $document, string $reference): bool
    {
        $target = $document;
        foreach (explode('/', substr($reference, 2)) as $segment) {
            $key = strtr($segment, ['~1' => '/', '~0' => '~']);
            if (! is_array($target) || ! array_key_exists($key, $target)) {
                return false;
            }

            $target = $target[$key];
        }

        return true;
    }
}
