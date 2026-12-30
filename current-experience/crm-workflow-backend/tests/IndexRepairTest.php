<?php

declare(strict_types=1);

namespace Portfolio\CrmWorkflow\Tests;

use PHPUnit\Framework\TestCase;
use Portfolio\CrmWorkflow\Application\IndexRepair;

final class IndexRepairTest extends TestCase
{
    public function testAfterARebuildTheSameLinkRequiresNoAction(): void
    {
        self::assertSame(IndexRepair::Rebuild, IndexRepair::decide('deal-a', null, true, true, 3, 3));
        self::assertSame(IndexRepair::Keep, IndexRepair::decide('deal-a', 'deal-a', true, true, 4, 4));
    }

    public function testAmbiguousOrLiveRecordsAreHeld(): void
    {
        self::assertSame(IndexRepair::Review, IndexRepair::decide(null, null, true, true, 3, 3));
        self::assertSame(IndexRepair::Review, IndexRepair::decide('deal-a', 'deal-b', true, true, 3, 3));
        self::assertSame(IndexRepair::Review, IndexRepair::decide('deal-a', null, true, false, 3, 3));
        self::assertSame(IndexRepair::Review, IndexRepair::decide('deal-a', null, false, true, 3, 3));
        self::assertSame(IndexRepair::Review, IndexRepair::decide('deal-a', null, true, true, 3, 4));
    }
}
