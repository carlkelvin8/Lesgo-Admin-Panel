<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Privilege changes must leave an audit trail. The permission-change audit insert omitted the
 * NOT NULL `occurred_at` column (no DB default exists), failed, and the error was swallowed, so
 * role/permission changes were never recorded. On PostgreSQL it also aborted the request's
 * transaction.
 */
class AdminAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_an_admins_role_is_recorded_in_the_audit_log(): void
    {
        $super = User::factory()->create(['role' => 'admin', 'admin_role' => 'super_admin', 'is_active' => true]);
        $target = User::factory()->create(['role' => 'admin', 'admin_role' => 'operations', 'is_active' => true]);

        $this->actingAs($super)->put(route('admin.users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'phone_number' => null,
            'role' => 'admin',
            'admin_role' => 'support',
            'admin_permissions' => [],
            'is_active' => '1',
        ])->assertRedirect();

        $log = AuditLog::where('action', 'update_user_permissions')->first();
        $this->assertNotNull($log, 'privilege change was not audited');
        $this->assertSame($super->id, $log->user_id);
        $this->assertSame($target->id, (int) $log->resource_id);
        $this->assertSame('operations', $log->old_values['admin_role']);
        $this->assertSame('support', $log->new_values['admin_role']);
        $this->assertNotNull($log->occurred_at);
    }

    public function test_delegated_user_management_preserves_the_admin_account_boundary(): void
    {
        $operator = User::factory()->create([
            'role' => 'admin', 'admin_role' => 'operations', 'admin_permissions' => ['users.manage'], 'is_active' => true,
        ]);
        $administrator = User::factory()->create(['role' => 'admin', 'admin_role' => 'super_admin', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($operator);
        $this->get(route('admin.users.edit', $administrator))->assertForbidden();
        $this->get(route('admin.users.edit', $customer))->assertOk()->assertDontSee('value="admin"', false);
    }

    public function test_audit_entries_get_occurred_at_even_when_the_writer_omits_it(): void
    {
        $log = AuditLog::create(['action' => 'example_without_timestamp']);

        $this->assertNotNull($log->fresh()->occurred_at);
    }
}
