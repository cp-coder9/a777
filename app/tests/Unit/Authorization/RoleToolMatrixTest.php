<?php

declare(strict_types=1);

namespace Architex\Tests\Unit\Authorization;

use Architex\Platform\Authorization\RoleToolMatrix;
use Architex\Platform\Toolbox\ProductionToolRegistry;
use Architex\Platform\Wingman\WingmanRoleTutorials;
use PHPUnit\Framework\TestCase;

final class RoleToolMatrixTest extends TestCase
{
    /** The 51 toolbox ids served by GET /api/v1/toolbox/definitions on the merged build. */
    private const TOOL_IDS = ['professional_fee_calculator', 'fenestration_xa_calculator', 'r_value_thermal_calculator', 'sans_forms_checklist_builder', 'drawing_compliance_precheck', 'refuse_area_calculator', 'sa_council_drawing_compliance_navigator', 'beam_quick_check', 'rational_runoff_calculator', 'voltage_drop_calculator', 'concrete_quantity_calculator', 'masonry_quantity_calculator', 'finishes_quantity_calculator', 'tender_rate_build_up_calculator', 'labour_productivity_calculator', 'boq_takeoff', 'site_diary_entry', 'drawing_register', 'technical_brief', 'doc_control_issue', 'cpd_standalone', 'soft_cost_estimator', 'brief_wizard', 'proposal_comparison', 'progress_viewer', 'payment_dashboard', 'rfi_generator', 'workforce_timesheet', 'plant_register', 'tender_bid_bench', 'snag_creator', 'material_procurement', 'payment_claim_builder', 'shop_drawing_submission', 'package_scope_viewer', 'snag_evidence_upload', 'rfi_response', 'catalogue_manager', 'quote_response', 'delivery_note', 'warranty_upload', 'cad_upload_check', 'freelancer_timesheet', 'deliverable_submission', 'freelancer_resource_centre', 'admin_governance', 'audit_trail_viewer', 'ai_review_queue', 'payment_rate_config', 'user_verification_console', 'fee_tariff_editor'];

    public function testEverySavedProfileHasAnEntry(): void
    {
        foreach (WingmanRoleTutorials::roles() as $role) self::assertTrue(RoleToolMatrix::known($role), $role);
    }

    public function testEveryAssignedIdExistsAndEveryToolAndWorkspaceIsAssigned(): void
    {
        $workspaceIds = array_column(json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/public/assets/tool-registry.json'), true)['tools'], 'id');
        $toolIds = self::TOOL_IDS;
        self::assertCount(51, $toolIds);
        $usedTools = $usedWorkspaces = [];
        foreach (RoleToolMatrix::ROLES as $role => $def) {
            foreach (array_merge(RoleToolMatrix::SHARED_WORKSPACES, $def['workspaces']) as $id) { self::assertContains($id, $workspaceIds, "$role workspace $id"); $usedWorkspaces[$id] = true; }
            foreach ($def['toolbox'] as $id) { self::assertContains($id, $toolIds, "$role tool $id"); $usedTools[$id] = true; }
            foreach (array_keys($def['counterparts']) as $other) self::assertTrue(RoleToolMatrix::known($other), "$role counterpart $other");
        }
        self::assertSame([], array_values(array_diff($toolIds, array_keys($usedTools))));
        self::assertSame([], array_values(array_diff($workspaceIds, array_keys($usedWorkspaces))));
    }

    public function testDashboardsAreDistinctPerRole(): void
    {
        $seen = [];
        foreach (RoleToolMatrix::roles() as $role) {
            $key = json_encode([RoleToolMatrix::workspaces($role, true), RoleToolMatrix::toolbox($role, true), RoleToolMatrix::ROLES[$role]['workflow']]);
            self::assertArrayNotHasKey($key, $seen, "$role shares a dashboard with " . ($seen[$key] ?? ''));
            $seen[$key] = $role;
        }
    }

    public function testPlatformToolsNeedAPlatformGrant(): void
    {
        self::assertSame([], RoleToolMatrix::toolbox('platform_admin', false));
        foreach (RoleToolMatrix::roles() as $role) {
            self::assertSame([], array_values(array_intersect(RoleToolMatrix::PLATFORM_TOOLS, RoleToolMatrix::toolbox($role, false))), $role);
        }
        self::assertContains('user_verification_console', RoleToolMatrix::toolbox('platform_admin', true));
    }

    public function testCatalogueClosesUnassignedWorkspaces(): void
    {
        $catalogue = array_column(ProductionToolRegistry::workspaceCatalogue('owner', 'supplier'), null, 'id');
        self::assertTrue($catalogue['supplier_catalog']['access']['read']);
        self::assertFalse($catalogue['engineering_calc']['access']['read']);
        self::assertSame('not_assigned_to_role', $catalogue['engineering_calc']['access']['reason']);
        self::assertFalse($catalogue['iconography_registry']['access']['read']);
        self::assertTrue($catalogue['team_workspace']['access']['read']);
    }

    /** Tools that open inside a native workspace must have that workspace assigned, or the tile opens nothing. */
    public function testEveryNativeToolHasItsWorkspace(): void
    {
        $native = [
            'professional_fee_calculator' => 'fee_proposal',
            'fenestration_xa_calculator' => 'xa',
            'r_value_thermal_calculator' => 'xa',
            'drawing_compliance_precheck' => 'xa',
            'sans_forms_checklist_builder' => 'xa',
            'sa_council_drawing_compliance_navigator' => 'drawing_compliance_navigator',
        ];
        foreach (RoleToolMatrix::roles() as $role) {
            $workspaces = RoleToolMatrix::workspaces($role, true);
            foreach (RoleToolMatrix::toolbox($role, true) as $tool) {
                if (isset($native[$tool])) {
                    self::assertContains($native[$tool], $workspaces, "$role has $tool but not its workspace");
                }
            }
        }
    }

    public function testPlatformGrantAddsPlatformToolsToAnyProfile(): void
    {
        foreach (RoleToolMatrix::PLATFORM_TOOLS as $tool) {
            self::assertContains($tool, RoleToolMatrix::toolbox('client', true));
            self::assertNotContains($tool, RoleToolMatrix::toolbox('client', false));
            self::assertNotContains($tool, RoleToolMatrix::toolbox('platform_admin', false));
        }
        self::assertContains('iconography_registry', RoleToolMatrix::workspaces('architect', true));
        self::assertNotContains('iconography_registry', RoleToolMatrix::workspaces('architect', false));
    }

    public function testPlatformGrantAddsAdminGovernanceAndAuditTrailToAnyProfile(): void
    {
        foreach (['client','architect','supplier'] as $role) {
            foreach (['admin_governance','audit_trail_viewer'] as $tool) {
                self::assertContains($tool, RoleToolMatrix::toolbox($role, true), "$role with platform grant must see $tool");
            }
        }
        self::assertNotContains('admin_governance', RoleToolMatrix::toolbox('client', false));
        self::assertNotContains('audit_trail_viewer', RoleToolMatrix::toolbox('client', false));
    }
}
