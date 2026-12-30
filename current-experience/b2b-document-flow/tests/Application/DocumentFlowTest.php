<?php

declare(strict_types=1);

namespace Portfolio\DocumentFlow\Tests\Application;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Portfolio\DocumentFlow\Application\PlanIncomingPackage;
use Portfolio\DocumentFlow\Application\ReconcileDocumentFlow;
use Portfolio\DocumentFlow\Application\VerifiedAuthorityProvider;
use Portfolio\DocumentFlow\Domain\Authority;
use Portfolio\DocumentFlow\Domain\DocumentPackage;

final class DocumentFlowTest extends TestCase
{
    public function testServiceEntitiesAreFilteredAndAuthorityIsChecked(): void
    {
        $package = new DocumentPackage('package-1', 'org-1', [
            ['entity_id' => 'service-1', 'type' => 'delivery_receipt', 'direction' => 'incoming', 'status' => 'received'],
            ['entity_id' => 'document-1', 'type' => 'acceptance_act', 'direction' => 'incoming', 'status' => 'received'],
        ]);
        $authority = new Authority('employee-1', 'org-1', 'employee-1', 'valid',
            certificateVerified: true,
            delegationBoundToSignerAndOrganization: true,
            documentActionWithinGrantedScope: true,
        );

        $plan = (new PlanIncomingPackage())->handle($package, $authority);

        self::assertSame(['document-1'], $plan->documents);
        self::assertSame(['service-1'], $plan->ignoredServiceEntities);
        self::assertSame([], $plan->manualReview);
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function invalidEntities(): iterable
    {
        $act = ['entity_id' => 'act', 'type' => 'acceptance_act', 'direction' => 'incoming', 'status' => 'received'];
        yield 'non-list' => [['act' => $act]];
        yield 'scalar entry after a valid document' => [[$act, 'receipt']];
        yield 'missing type' => [[['entity_id' => 'act']]];
        yield 'invalid status' => [[['status' => 1] + $act]];
        yield 'list of fields without names' => [[['fields' => ['a', 'b']] + $act]];
        yield 'null is not a map' => [[['fields' => null] + $act]];
        yield 'unexpected envelope key' => [[['extra' => 'value'] + $act]];
    }

    /** @param array<array-key, mixed> $entities */
    #[DataProvider('invalidEntities')]
    public function testMalformedPackageFailsBeforePlanning(array $entities): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DocumentPackage('bundle', 'shop', $entities);
    }

    public function testOnePackageCanContainDifferentScopesForTheSameEmployee(): void
    {
        $package = new DocumentPackage('bundle', 'shop', [
            ['entity_id' => 'notice', 'type' => 'delivery_receipt', 'direction' => 'incoming', 'status' => 'received'],
            ['entity_id' => 'act', 'type' => 'acceptance_act', 'direction' => 'incoming', 'status' => 'received'],
            ['entity_id' => 'balance', 'type' => 'reconciliation_act', 'direction' => 'incoming', 'status' => 'received'],
        ]);
        $provider = new class implements VerifiedAuthorityProvider {
            /** @var list<string> */
            public array $checked = [];

            public function forDocument(DocumentPackage $package, array $entity): Authority
            {
                $this->checked[] = $entity['entity_id'];
                return new Authority('demo', $package->organizationId, 'demo', 'valid',
                    certificateVerified: true,
                    delegationBoundToSignerAndOrganization: true,
                    documentActionWithinGrantedScope: $entity['type'] === 'acceptance_act',
                );
            }
        };

        $plan = (new PlanIncomingPackage())->handle($package, $provider);

        self::assertSame(['act', 'balance'], $provider->checked);
        self::assertSame(['notice'], $plan->ignoredServiceEntities);
        self::assertSame(['act'], $plan->documents);
        self::assertSame(['balance:document_action_not_authorized'], $plan->manualReview);
    }

    public function testUnconfirmedAuthorityAndStatusGapGoToManualReview(): void
    {
        $package = new DocumentPackage('package-2', 'org-1', [
            ['entity_id' => 'document-2', 'type' => 'transfer_document', 'direction' => 'incoming', 'status' => 'received'],
        ]);
        $authority = new Authority('employee-1', 'org-1', 'employee-1', 'expired',
            certificateVerified: true,
            delegationBoundToSignerAndOrganization: true,
            documentActionWithinGrantedScope: true,
        );

        $plan = (new PlanIncomingPackage())->handle($package, $authority);
        $sync = (new ReconcileDocumentFlow())->decide('received', 'completed');

        self::assertSame(['document-2:authority_not_confirmed'], $plan->manualReview);
        self::assertSame('manual_review', $sync['result']);
    }
}
