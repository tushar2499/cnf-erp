<?php

namespace Tests\Feature\Accounting;

/**
 * The posting rules page is not a server-side table, so its edit button carries the names itself.
 */
class MappingAuditInfoTest extends AccountingTestCase
{
    public function test_a_rule_edit_button_carries_who_created_and_updated_it(): void
    {
        $user = $this->superUser();
        $user->forceFill(['name' => 'Karim'])->save();
        $this->map('freights.customer_bill', 'revenue', 'ar', 'sales')->forceFill(['created_by' => $user->id])->save();

        $this->actingAs($user)->get(route('admin.accounting.mappings.index'))
            ->assertOk()
            ->assertSee('data-audit-info="{&quot;created_by&quot;:&quot;Karim&quot;', false)
            ->assertSee('&quot;updated_by&quot;:&quot;Not recorded&quot;', false);
    }
}
