<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Diabetes;

use App\Enums\DiabetesTypeEnum;
use App\Services\Diabetes\DiabetesKnowledgeRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DiabetesKnowledgeRepositoryTest extends TestCase
{
    #[Test]
    public function it_ranks_type_specific_evidence_for_the_requested_topic(): void
    {
        $results = (new DiabetesKnowledgeRepository)->search(
            'post meal walking glucose',
            DiabetesTypeEnum::Type2,
            3,
        );

        $this->assertSame('type-2-postmeal-walking', $results[0]['id']);
        $this->assertNotEmpty($results[0]['sources'][0]['url']);
    }

    #[Test]
    public function it_does_not_return_guidance_for_an_incompatible_diabetes_type(): void
    {
        $results = (new DiabetesKnowledgeRepository)->search(
            'exercise ketones',
            DiabetesTypeEnum::Gestational,
            8,
        );

        $this->assertNotContains('type-1-exercise-safety', array_column($results, 'id'));
        $this->assertNotContains('type-2-postmeal-walking', array_column($results, 'id'));
        $this->assertContains('gestational-diabetes-supervision', array_column($results, 'id'));
    }
}
