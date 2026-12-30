<?php

declare(strict_types=1);

namespace Portfolio\CrmWorkflow\Tests;

use DomainException;
use PDO;
use PHPUnit\Framework\TestCase;
use Portfolio\CrmWorkflow\Application\ChangeTaskParticipantStage;
use Portfolio\CrmWorkflow\Application\TaskParticipantStages;
use Portfolio\CrmWorkflow\Infrastructure\SQLite\PdoTaskStageGateway;

final class TaskStagesTest extends TestCase
{
    public function testOnlyOneOfFourRequestsChangesStoredState(): void
    {
        $db = new PDO('sqlite::memory:');
        $policy = new TaskParticipantStages();
        $gateway = new PdoTaskStageGateway($db, $policy);
        $service = new ChangeTaskParticipantStage($gateway, $policy);
        $fixture = file_get_contents(__DIR__ . '/../examples/task-participant-stages.json');
        self::assertIsString($fixture);
        $scenario = json_decode($fixture, true, flags: JSON_THROW_ON_ERROR);
        $task = $scenario['server_task'];
        $db->prepare('INSERT INTO task_stage_context VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
            $task['task_id'], $task['board_id'], $task['version'],
            json_encode($task['current_participant_ids'], JSON_THROW_ON_ERROR),
            json_encode($task['allowed_stage_ids'], JSON_THROW_ON_ERROR),
            json_encode($task['editor_ids'], JSON_THROW_ON_ERROR),
            json_encode($task['saved_stages'], JSON_THROW_ON_ERROR),
        ]);

        $results = [];
        foreach ($scenario['requests'] as $request) {
            try {
                $service->handle(
                    $task['task_id'], $request['session_actor_id'], $request['expected_version'],
                    $request['participant_id'], $request['target_stage'],
                );
                $results[] = 'saved';
            } catch (DomainException $error) {
                $results[] = $error->getMessage();
            }

            // Reload after every request, including failures, to catch partial writes.
            $stored = $gateway->loadForActor($task['task_id'], 'lead-demo');
            self::assertSame(2, $stored->version);
            self::assertContains(['participant_id' => 'former-employee', 'stage' => 'done'], $stored->savedStages);
            self::assertSame([
                ['participant_id' => 'employee-a', 'stage' => 'in_progress'],
                ['participant_id' => 'employee-b', 'stage' => 'done'],
            ], $policy->visible($stored->participantIds, $stored->savedStages));
        }

        self::assertSame([
            'saved',
            'Former participant stage must not be changed from this task.',
            'Task edit permission is required.',
            'Task changed; reload the card before editing.',
        ], $results);
    }
}
