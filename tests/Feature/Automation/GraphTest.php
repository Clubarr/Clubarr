<?php

namespace Tests\Feature\Automation;

use App\Automation\Graph;
use App\Automation\Nodes\Triggers\EventTrigger;
use App\Automation\Registry;
use App\Enums\ServerType;
use App\Models\MediaServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\Automation\BuildsWorkflows;
use Tests\TestCase;

class GraphTest extends TestCase
{
    use BuildsWorkflows, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerTestNodes();
    }

    /** @param array<string, mixed> $graph */
    private function errors(array $graph): array
    {
        return Graph::from($graph)->errors(app(Registry::class));
    }

    private function flat(array $errors): string
    {
        return implode(' | ', array_merge(...array_values($errors ?: [[]])));
    }

    public function test_a_trigger_followed_by_an_action_is_valid(): void
    {
        $this->assertSame([], $this->errors($this->chain('trigger.event', ['event' => 'member.access_ended'], [['test.record', ['label' => 'a']]])));
    }

    public function test_a_workflow_needs_exactly_one_trigger_and_an_action(): void
    {
        $this->assertStringContainsString('Add a trigger', $this->flat($this->errors(['nodes' => [['id' => 'a', 'type' => 'test.record', 'config' => ['label' => 'x']]], 'edges' => []])));
        $this->assertStringContainsString('Add at least one action', $this->flat($this->errors($this->chain('trigger.manual', [], []))));
        $two = $this->chain('trigger.manual', [], [['test.record', ['label' => 'a']]]);
        $two['nodes'][] = ['id' => 't2', 'type' => 'trigger.manual', 'config' => []];
        $this->assertStringContainsString('exactly one trigger', $this->flat($this->errors($two)));
    }

    public function test_circles_unconnected_steps_and_unknown_steps_are_refused(): void
    {
        $graph = $this->chain('trigger.manual', [], [['test.record', ['label' => 'a']], ['test.record', ['label' => 'b']]]);
        $graph['edges'][] = ['id' => 'back', 'source' => 'n1', 'target' => 'n0', 'branch' => null];
        $this->assertStringContainsString('circle', $this->flat($this->errors($graph)));

        $loose = $this->chain('trigger.manual', [], [['test.record', ['label' => 'a']]]);
        $loose['nodes'][] = ['id' => 'alone', 'type' => 'test.record', 'config' => ['label' => 'b']];
        $loose['nodes'][] = ['id' => 'odd', 'type' => 'nope.unknown', 'config' => []];
        $errors = $this->errors($loose);
        $this->assertStringContainsString('not connected', implode(' ', $errors['alone']));
        $this->assertStringContainsString('not known', implode(' ', $errors['odd']));
    }

    public function test_conditions_connect_from_yes_or_no_and_config_is_checked(): void
    {
        $graph = $this->chain('trigger.manual', [], [['test.answer', ['answer' => true]], ['test.record', ['label' => '']]]);
        $errors = $this->errors($graph);
        $this->assertStringContainsString('"yes" or "no"', implode(' ', $errors['n0']));
        $this->assertStringContainsString('Label is required', implode(' ', $errors['n1']));

        $event = $this->errors($this->chain('trigger.event', ['event' => 'something.made_up'], [['test.record', ['label' => 'a']]]));
        $this->assertStringContainsString('Choose a value for Event', implode(' ', $event['t']));
    }

    public function test_a_server_must_be_able_to_do_what_the_step_asks(): void
    {
        $silo = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.local', 'api_key' => 'k']);
        $jellyfin = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $on = fn (MediaServer $s) => $this->errors($this->chain('trigger.event', ['event' => 'member.access_ended'], [['test.server', ['server' => $s->id]]]));

        $this->assertStringContainsString("Silo can't do this: Change library access", $this->flat($on($silo)));
        $this->assertSame([], $on($jellyfin));
        $this->assertStringContainsString('no longer exists', $this->flat($this->errors($this->chain('trigger.event', ['event' => 'member.access_ended'], [['test.server', ['server' => 999]]]))));
    }

    public function test_a_step_that_needs_a_member_needs_a_trigger_that_gives_one(): void
    {
        $jellyfin = MediaServer::create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'k']);
        $errors = $this->errors($this->chain('trigger.schedule', ['every' => 'daily', 'time' => '08:00'], [['test.server', ['server' => $jellyfin->id]]]));
        $this->assertStringContainsString('needs a member', implode(' ', $errors['n0']));
    }

    public function test_an_invalid_workflow_can_be_saved_as_a_draft_but_not_turned_on(): void
    {
        $workflow = $this->workflow($this->chain('trigger.manual', [], []), false);
        $this->assertFalse($workflow->enabled);
        $this->expectException(ValidationException::class);
        $this->workflow($this->chain('trigger.manual', [], []));
    }

    public function test_wrong_types_are_validation_errors_and_connections_are_limited(): void
    {
        $errors = $this->errors($this->chain('trigger.schedule', ['every' => 'weekly', 'time' => ['08:00'], 'weekdays' => [[1]]], [['test.server', ['server' => [1]]]]));
        $this->assertNotEmpty($errors['t']);
        $this->assertNotEmpty($errors['n0']);

        $graph = $this->chain('trigger.manual', [], [['test.record', ['label' => 'a']]]);
        $graph['edges'] = array_fill(0, 250, ['source' => 't', 'target' => 'n0', 'branch' => null]);
        $this->assertStringContainsString('at most 200 connections', $this->flat($this->errors($graph)));
    }

    public function test_event_catalogue_is_grouped_and_malformed_event_is_a_validation_error(): void
    {
        $trigger = new EventTrigger;
        $field = $trigger->fields()[0];
        $this->assertSame('Requests', $field['groups']['request.retry_scheduled']);
        $this->assertSame('Media servers', $field['groups']['server.library_sync_held']);
        $this->assertSame('user', $trigger->subjectFor(['event' => 'extension.declined']));
        $this->assertSame('server', $trigger->subjectFor(['event' => 'account.imported_many']));
        $this->assertSame('none', $trigger->subjectFor(['event' => 'invitation.revoked']));
        $this->assertSame(array_keys($field['options']), array_keys($field['groups']));
        $this->assertNotEmpty($this->errors($this->chain('trigger.event', ['event' => ['bad']], [['test.record', ['label' => 'x']]]))['t']);
    }
}
