<?php

namespace Tests\Unit;

use App\Support\FactoryName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FactoryNameTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function equivalentNames(): array
    {
        return [
            'spasi' => ['Factory 1', 'Factory1'],
            'singkat' => ['F1', 'Factory 1'],
            'strip' => ['FACTORY-1', 'f 1'],
            'nol depan' => ['Factory 01', 'F1'],
        ];
    }

    #[DataProvider('equivalentNames')]
    public function test_equivalent_factory_names_share_a_key(string $left, string $right): void
    {
        $this->assertSame(FactoryName::key($left), FactoryName::key($right));
    }

    public function test_other_factory_names_stay_apart(): void
    {
        $this->assertNotSame(FactoryName::key('Factory 1'), FactoryName::key('Factory 2'));
        $this->assertNotSame(FactoryName::key('Factory 1'), FactoryName::key('Plant A'));
    }

    public function test_preferred_keeps_explicit_factory_spelling(): void
    {
        $this->assertSame('Factory 1', FactoryName::preferred(['F1', 'Factory 1', 'F1']));
        $this->assertSame('Plant A', FactoryName::preferred(['Plant A']));
    }

    public function test_cell_key_ignores_case_and_extra_spaces(): void
    {
        $this->assertSame('f1-13', FactoryName::cellKey('  F1-13 '));
        $this->assertSame('f1-13', FactoryName::cellKey('f1-13'));
        $this->assertSame('f1-13', FactoryName::cellKey('F1 - 13'));
        $this->assertSame('f1-13', FactoryName::cellKey('F1_13'));
        $this->assertNotSame(FactoryName::cellKey('F1-13'), FactoryName::cellKey('F1 13'));
    }
}
