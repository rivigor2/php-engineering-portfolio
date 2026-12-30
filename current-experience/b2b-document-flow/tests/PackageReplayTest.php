<?php

declare(strict_types=1);

namespace Portfolio\DocumentFlow\Tests;

use DomainException;
use PDO;
use PHPUnit\Framework\TestCase;
use Portfolio\DocumentFlow\Application\ApplyIncomingPackage;
use Portfolio\DocumentFlow\Application\MapActToCrmFields;
use Portfolio\DocumentFlow\Application\PlanIncomingPackage;
use Portfolio\DocumentFlow\Application\ProcessIncomingPackage;
use Portfolio\DocumentFlow\Application\ReconcileDocumentFlow;
use Portfolio\DocumentFlow\Application\VerifiedAuthorityProvider;
use Portfolio\DocumentFlow\Domain\Authority;
use Portfolio\DocumentFlow\Domain\DocumentPackage;
use Portfolio\DocumentFlow\Infrastructure\SQLite\PdoDocumentFlowStore;

final class PackageReplayTest extends TestCase
{
    public function testDuplicateAndConflictingPayloadCannotAdvanceDocumentVersion(): void
    {
        $fixture = file_get_contents(__DIR__ . '/../examples/incoming-package.json');
        self::assertIsString($fixture);
        $input = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
        $package = new DocumentPackage($input['package_id'], $input['organization_id'], $input['entities']);
        $org = $package->organizationId;
        $delivery = $input['delivery_id'];
        $db = new PDO('sqlite::memory:');
        $store = new PdoDocumentFlowStore($db);
        $db->prepare('INSERT INTO crm_documents VALUES (?, ?, ?, ?, 1, ?)')->execute([
            $org, 'document-001', 'crm-act-demo', 'received', '[]',
        ]);
        $provider = new class implements VerifiedAuthorityProvider {
            public function forDocument(DocumentPackage $package, array $entity): Authority
            {
                return new Authority('signer', $package->organizationId, 'signer', 'valid', true, false, true, true);
            }
        };
        $processor = new ProcessIncomingPackage(new PlanIncomingPackage(), new ReconcileDocumentFlow(), $provider);
        $apply = new ApplyIncomingPackage($processor, new MapActToCrmFields(), $store);

        self::assertSame('applied', $apply->handle($delivery, $package)['result']);
        $stored = $store->document($org, 'document-001');
        self::assertNotNull($stored);
        self::assertSame(2, $stored['version']);
        self::assertSame(1250050, $stored['fields']['amount_minor']);
        $receipt = $store->receipt($org, $delivery);
        self::assertNotNull($receipt);

        $repeat = $apply->handle($delivery, $package);
        self::assertTrue($repeat['duplicate_delivery']);
        self::assertSame([], $repeat['changes']);
        self::assertSame($stored, $store->document($org, 'document-001'));

        $changed = $input['entities'];
        $changed[1]['fields']['amount'] = '1.00';
        try {
            $apply->handle($delivery, new DocumentPackage($package->packageId, $org, $changed));
            self::fail('A delivery ID must not authorize a replacement amount.');
        } catch (DomainException $error) {
            self::assertSame('Delivery ID already has another package payload.', $error->getMessage());
        }
        self::assertSame($stored, $store->document($org, 'document-001'));
        self::assertSame($receipt, $store->receipt($org, $delivery));
    }
}
