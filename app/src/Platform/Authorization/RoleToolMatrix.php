<?php

declare(strict_types=1);

namespace Architex\Platform\Authorization;

/**
 * Single source of truth for which workspace modules and toolbox tools belong to
 * each saved professional profile (registration_profiles.role_key), and what each
 * role's dashboard leads with. Membership permissions (owner/admin/member/viewer)
 * still apply on top of this: the matrix only ever narrows access.
 *
 * Platform governance tools are never granted by a saved profile. They need an
 * active platform_roles grant (PlatformRoleService::isPlatformAdmin).
 */
final class RoleToolMatrix
{
    /** Workspaces every project participant uses to collaborate across roles. */
    public const SHARED_WORKSPACES = ['project_passport','project_explorer','team_workspace','inbox_action','documents_drawings','meetings','wingman','feedback','cpd_learning'];

    /** Toolbox tools that need an active platform_admin grant, whatever the profile says. */
    public const PLATFORM_TOOLS = ['user_verification_console','payment_rate_config','fee_tariff_editor','ai_review_queue'];

    /** Workspace modules that need an active platform_admin grant. */
    public const PLATFORM_WORKSPACES = ['iconography_registry'];

    /** Profiles that a visitor may not pick on the public sign-up form. */
    public const NOT_SELF_REGISTRABLE = ['admin','platform_admin'];

    /** @var array<string,array{label:string,focus:string,workspaces:list<string>,toolbox:list<string>,kpis:list<string>,workflow:list<string>,counterparts:array<string,string>}> */
    public const ROLES = [
        'client' => ['label'=>'Client / Property Owner','focus'=>'Brief, appoint the team, approve decisions and release payments.',
            'workspaces'=>['professional_directory','fee_proposal','approvals_queue','payments_escrow','planning','municipal_tracker','market_insights','snag_manager','fm_bridge','dispute_resolution'],
            'toolbox'=>['technical_brief','soft_cost_estimator','brief_wizard','proposal_comparison','progress_viewer','payment_dashboard','snag_creator'],
            'kpis'=>['projects','approvals','payments','inbox'],
            'workflow'=>['Write the brief','Compare and accept fee proposals','Approve stage decisions','Release payments','Sign off snags at handover'],
            'counterparts'=>['architect'=>'Receives your brief, returns design stages for approval','quantity_surveyor'=>'Sends cost reports and payment certificates for approval','contractor'=>'Submits progress and payment claims','developer'=>'Shares portfolio decisions on the same project']],
        'developer' => ['label'=>'Property Developer','focus'=>'Portfolio viability, budget, approvals and risk.',
            'workspaces'=>['professional_directory','fee_proposal','approvals_queue','payments_escrow','planning','municipal_tracker','market_insights','bom','specforge','valuations','contract_admin','fm_bridge','dispute_resolution','insurance_register'],
            'toolbox'=>['technical_brief','soft_cost_estimator','brief_wizard','proposal_comparison','progress_viewer','payment_dashboard','snag_creator'],
            'kpis'=>['projects','approvals','payments','inbox'],
            'workflow'=>['Test viability and soft costs','Appoint professionals','Track municipal approval','Approve valuations and payments','Hand over to facilities'],
            'counterparts'=>['architect'=>'Delivers design and submissions','quantity_surveyor'=>'Owns cost control and valuations','town_planner'=>'Runs rezoning and land-use applications','client'=>'Co-owns approvals on shared projects']],
        'architect' => ['label'=>'Architect','focus'=>'Brief, design, council compliance and site administration.',
            'workspaces'=>['practice','planning','municipal','municipal_tracker','council_navigator','drawing_compliance_navigator','xa','forms','specforge','bom','bim_ifc','fee_proposal','compliance_hub','site_instructions','snag_manager','issues_rfis','refuse_calculator','nhbrc_enrolment'],
            'toolbox'=>['professional_fee_calculator','fenestration_xa_calculator','r_value_thermal_calculator','sans_forms_checklist_builder','drawing_compliance_precheck','refuse_area_calculator','sa_council_drawing_compliance_navigator','boq_takeoff','drawing_register','technical_brief','doc_control_issue','cpd_standalone','rfi_generator','snag_creator','rfi_response','freelancer_resource_centre'],
            'kpis'=>['projects','rfis','inbox','toolRuns'],
            'workflow'=>['Take the client brief','Issue fee proposal','Design and check SANS 10400 compliance','Submit to council','Answer RFIs and issue site instructions','Close out snags'],
            'counterparts'=>['client'=>'Approves your brief, fees and design stages','engineer'=>'Returns structural and services input on RFIs','quantity_surveyor'=>'Prices your drawings and BOQ','contractor'=>'Raises RFIs and builds from your issued drawings','town_planner'=>'Clears zoning before your council submission']],
        'bep' => ['label'=>'Built Environment Professional','focus'=>'Appointment, compliance and technical coordination.',
            'workspaces'=>['practice','planning','municipal','compliance_hub','xa','forms','specforge','bom','engineering_calc','itp','fee_proposal','issues_rfis','drawing_compliance_navigator'],
            'toolbox'=>['professional_fee_calculator','fenestration_xa_calculator','r_value_thermal_calculator','sans_forms_checklist_builder','drawing_compliance_precheck','refuse_area_calculator','sa_council_drawing_compliance_navigator','beam_quick_check','rational_runoff_calculator','voltage_drop_calculator','drawing_register','technical_brief','doc_control_issue','cpd_standalone','rfi_response','freelancer_resource_centre'],
            'kpis'=>['projects','rfis','inbox','toolRuns'],
            'workflow'=>['Accept appointment','Run compliance checks','Coordinate specifications','Respond to RFIs'],
            'counterparts'=>['architect'=>'Coordinates design packages with you','engineer'=>'Shares calculations','contractor'=>'Raises RFIs to you']],
        'engineer' => ['label'=>'Consulting Engineer','focus'=>'Calculations, inspection and test plans, site instructions and NCRs.',
            'workspaces'=>['practice','engineering_calc','itp','safety','site_instructions','ncr_manager','xa','specforge','forms','issues_rfis','compliance_hub','fee_proposal','bim_ifc','drawing_compliance_navigator'],
            'toolbox'=>['professional_fee_calculator','fenestration_xa_calculator','r_value_thermal_calculator','sans_forms_checklist_builder','drawing_compliance_precheck','sa_council_drawing_compliance_navigator','beam_quick_check','rational_runoff_calculator','voltage_drop_calculator','concrete_quantity_calculator','masonry_quantity_calculator','finishes_quantity_calculator','drawing_register','technical_brief','doc_control_issue','cpd_standalone','rfi_generator','rfi_response','freelancer_resource_centre'],
            'kpis'=>['projects','rfis','inbox','toolRuns'],
            'workflow'=>['Run design calculations','Set inspection and test plans','Inspect and raise NCRs','Answer RFIs and issue site instructions'],
            'counterparts'=>['architect'=>'Sends design coordination and RFIs','contractor'=>'Builds to your ITPs and closes your NCRs','site_manager'=>'Books your inspections','fire_engineer'=>'Coordinates fire design']],
        'quantity_surveyor' => ['label'=>'Quantity Surveyor','focus'=>'Cost planning, BOQ, procurement, valuations and payment certificates.',
            'workspaces'=>['practice','bom','specforge','rfq_marketplace','supplier_catalog','payments_escrow','valuations','contract_admin','fee_proposal','market_insights','dispute_resolution'],
            'toolbox'=>['professional_fee_calculator','concrete_quantity_calculator','masonry_quantity_calculator','finishes_quantity_calculator','tender_rate_build_up_calculator','labour_productivity_calculator','boq_takeoff','cpd_standalone','soft_cost_estimator','payment_dashboard'],
            'kpis'=>['projects','payments','inbox','toolRuns'],
            'workflow'=>['Take off quantities and build the BOQ','Run tenders and RFQs','Value work done','Certify payments','Manage variations and disputes'],
            'counterparts'=>['architect'=>'Supplies drawings for take-off','contractor'=>'Submits payment claims you value','supplier'=>'Quotes against your RFQs','client'=>'Approves your payment certificates']],
        'town_planner' => ['label'=>'Town Planner','focus'=>'Zoning, land-use applications, environmental and municipal tracking.',
            'workspaces'=>['practice','planning','municipal','municipal_tracker','council_navigator','compliance_hub','environmental_heritage','eia_workspace','forms','fee_proposal','drawing_compliance_navigator'],
            'toolbox'=>['professional_fee_calculator','refuse_area_calculator','sa_council_drawing_compliance_navigator','rational_runoff_calculator','cpd_standalone'],
            'kpis'=>['projects','inbox','toolRuns','invitations'],
            'workflow'=>['Check zoning and title conditions','Prepare land-use application','Run environmental and heritage screening','Track the municipal decision'],
            'counterparts'=>['architect'=>'Designs within the rights you secure','developer'=>'Commissions rezoning','land_surveyor'=>'Provides survey and SG diagrams']],
        'land_surveyor' => ['label'=>'Land Surveyor','focus'=>'Survey jobs, site levels and diagrams.',
            'workspaces'=>['practice','survey_geomatics','planning','issues_rfis','fee_proposal'],
            'toolbox'=>['professional_fee_calculator','rational_runoff_calculator','cpd_standalone'],
            'kpis'=>['projects','inbox','toolRuns','invitations'],
            'workflow'=>['Accept survey job','Capture and issue survey data','Answer setting-out RFIs'],
            'counterparts'=>['town_planner'=>'Uses your diagrams','architect'=>'Designs on your site survey','contractor'=>'Sets out from your data']],
        'energy_professional' => ['label'=>'Energy Professional','focus'=>'SANS 10400-XA energy compliance and thermal performance.',
            'workspaces'=>['practice','xa','engineering_calc','compliance_hub','forms','fee_proposal'],
            'toolbox'=>['professional_fee_calculator','fenestration_xa_calculator','r_value_thermal_calculator','sans_forms_checklist_builder','voltage_drop_calculator','cpd_standalone'],
            'kpis'=>['projects','inbox','toolRuns','invitations'],
            'workflow'=>['Run fenestration and R-value checks','Complete XA forms','Sign off energy compliance'],
            'counterparts'=>['architect'=>'Sends glazing and wall build-ups','engineer'=>'Coordinates services loads']],
        'fire_engineer' => ['label'=>'Fire Engineer','focus'=>'Rational fire design, compliance and inspections.',
            'workspaces'=>['practice','engineering_calc','compliance_hub','municipal','forms','itp','issues_rfis','fee_proposal','xa'],
            'toolbox'=>['professional_fee_calculator','sans_forms_checklist_builder','drawing_compliance_precheck','cpd_standalone','rfi_response'],
            'kpis'=>['projects','rfis','inbox','toolRuns'],
            'workflow'=>['Prepare rational fire design','Check drawings for SANS 10400-T','Inspect installations','Answer RFIs'],
            'counterparts'=>['architect'=>'Incorporates your fire layout','engineer'=>'Coordinates structure and services','contractor'=>'Installs to your design']],
        'cpm' => ['label'=>'Construction Project Manager','focus'=>'Programme, contract administration and site control.',
            'workspaces'=>['practice','contract_admin','approvals_queue','issues_rfis','ncr_manager','safety','itp','site_instructions','snag_manager','bom','engineering_calc','valuations','dispute_resolution','contractor_compliance','fee_proposal'],
            'toolbox'=>['professional_fee_calculator','beam_quick_check','concrete_quantity_calculator','masonry_quantity_calculator','finishes_quantity_calculator','labour_productivity_calculator','site_diary_entry','drawing_register','doc_control_issue','cpd_standalone','progress_viewer','rfi_generator','snag_creator'],
            'kpis'=>['projects','rfis','approvals','inbox'],
            'workflow'=>['Set programme and contract','Chair site meetings','Track RFIs and NCRs','Recommend valuations','Run practical completion'],
            'counterparts'=>['client'=>'Reports progress and recommends approvals','contractor'=>'Directs the works','quantity_surveyor'=>'Aligns valuations','architect'=>'Coordinates design changes']],
        'contractor' => ['label'=>'Main Contractor','focus'=>'Build, quality, safety, RFIs and payment claims.',
            'workspaces'=>['practice','issues_rfis','ncr_manager','itp','safety','site_instructions','contractor_compliance','snag_manager','bom','engineering_calc','forms','nhbrc_enrolment','insurance_register','rfq_marketplace','valuations','payments_escrow'],
            'toolbox'=>['beam_quick_check','voltage_drop_calculator','concrete_quantity_calculator','masonry_quantity_calculator','finishes_quantity_calculator','tender_rate_build_up_calculator','labour_productivity_calculator','boq_takeoff','site_diary_entry','drawing_register','doc_control_issue','payment_dashboard','rfi_generator','workforce_timesheet','plant_register','tender_bid_bench','snag_creator','material_procurement','payment_claim_builder','shop_drawing_submission','package_scope_viewer','snag_evidence_upload','rfi_response','delivery_note','warranty_upload'],
            'kpis'=>['projects','rfis','payments','inbox'],
            'workflow'=>['Price the tender','Run the site diary, labour and plant','Raise RFIs and close NCRs','Claim payment','Close snags and hand over warranties'],
            'counterparts'=>['architect'=>'Answers your RFIs and issues instructions','engineer'=>'Inspects to ITPs and raises NCRs','subcontractor'=>'Delivers packages under you','quantity_surveyor'=>'Values your claims','supplier'=>'Delivers materials']],
        'subcontractor' => ['label'=>'Subcontractor','focus'=>'Package scope, site safety, shop drawings and claims.',
            'workspaces'=>['practice','safety','itp','site_instructions','contractor_compliance','snag_manager','forms','issues_rfis','rfq_marketplace'],
            'toolbox'=>['voltage_drop_calculator','concrete_quantity_calculator','masonry_quantity_calculator','finishes_quantity_calculator','tender_rate_build_up_calculator','labour_productivity_calculator','boq_takeoff','site_diary_entry','doc_control_issue','payment_dashboard','rfi_generator','workforce_timesheet','plant_register','tender_bid_bench','snag_creator','material_procurement','payment_claim_builder','shop_drawing_submission','package_scope_viewer','snag_evidence_upload','rfi_response','warranty_upload'],
            'kpis'=>['projects','rfis','payments','inbox'],
            'workflow'=>['Confirm package scope','Submit shop drawings','Work safely to the ITP','Clear snags','Claim payment'],
            'counterparts'=>['contractor'=>'Issues your package and pays your claims','engineer'=>'Inspects your work','supplier'=>'Supplies your materials']],
        'supplier' => ['label'=>'Supplier','focus'=>'Catalogue, quotes, deliveries and warranties.',
            'workspaces'=>['supplier_catalog','rfq_marketplace','specforge','bom','forms','market_insights'],
            'toolbox'=>['payment_dashboard','tender_bid_bench','material_procurement','shop_drawing_submission','rfi_response','catalogue_manager','quote_response','delivery_note','warranty_upload'],
            'kpis'=>['projects','payments','inbox','toolRuns'],
            'workflow'=>['Keep the catalogue current','Respond to RFQs','Deliver with delivery notes','Upload warranties'],
            'counterparts'=>['quantity_surveyor'=>'Sends RFQs','contractor'=>'Orders and receives deliveries','subcontractor'=>'Orders package materials']],
        'site_manager' => ['label'=>'Site Manager','focus'=>'Daily site control: diary, labour, plant, inspections and snags.',
            'workspaces'=>['practice','engineering_calc','safety','itp','site_instructions','ncr_manager','snag_manager','forms','issues_rfis'],
            'toolbox'=>['beam_quick_check','concrete_quantity_calculator','masonry_quantity_calculator','finishes_quantity_calculator','labour_productivity_calculator','site_diary_entry','rfi_generator','workforce_timesheet','plant_register','snag_creator','material_procurement','delivery_note'],
            'kpis'=>['projects','rfis','inbox','toolRuns'],
            'workflow'=>['Open the site diary','Record labour and plant','Book inspections','Raise RFIs','Log snags'],
            'counterparts'=>['contractor'=>'Reports to the contractor','engineer'=>'Hosts inspections','health_safety'=>'Runs safety on site with you']],
        'health_safety' => ['label'=>'Health & Safety Officer','focus'=>'Safety files, permits, incidents and compliance.',
            'workspaces'=>['safety','practice','forms','contractor_compliance','ncr_manager','site_instructions'],
            'toolbox'=>['site_diary_entry','plant_register','cpd_standalone'],
            'kpis'=>['projects','inbox','toolRuns','invitations'],
            'workflow'=>['Approve safety files','Issue work permits','Inspect plant','Raise safety NCRs'],
            'counterparts'=>['contractor'=>'Submits safety files','site_manager'=>'Runs the site you audit','subcontractor'=>'Works under your permits']],
        'freelancer' => ['label'=>'Freelancer','focus'=>'Deliverables, timesheets and CAD checks.',
            'workspaces'=>['practice','forms','remote_desktop','specforge','drawing_compliance_navigator','xa'],
            'toolbox'=>['drawing_compliance_precheck','sa_council_drawing_compliance_navigator','drawing_register','payment_claim_builder','cad_upload_check','freelancer_timesheet','deliverable_submission','freelancer_resource_centre'],
            'kpis'=>['projects','payments','inbox','toolRuns'],
            'workflow'=>['Check CAD files','Log time','Submit deliverables','Claim payment'],
            'counterparts'=>['architect'=>'Briefs and reviews your deliverables','firm_admin'=>'Pays your timesheets']],
        'firm_admin' => ['label'=>'Firm Administrator','focus'=>'Practice billing, insurance, team and firm audit trail.',
            'workspaces'=>['practice','fee_proposal','payments_escrow','forms','insurance_register','professional_directory','market_insights','approvals_queue','admin_review'],
            'toolbox'=>['professional_fee_calculator','payment_dashboard','admin_governance','audit_trail_viewer'],
            'kpis'=>['projects','payments','approvals','inbox'],
            'workflow'=>['Manage the team and invitations','Issue fee proposals','Track payments','Review the firm audit trail'],
            'counterparts'=>['architect'=>'Works under the firm','freelancer'=>'Submits timesheets for payment','client'=>'Pays firm invoices']],
        'organisation_admin' => ['label'=>'Organisation Administrator','focus'=>'Members, approvals, insurance and organisation audit trail.',
            'workspaces'=>['practice','approvals_queue','insurance_register','professional_directory','admin_review','payments_escrow'],
            'toolbox'=>['admin_governance','audit_trail_viewer'],
            'kpis'=>['projects','approvals','inbox','invitations'],
            'workflow'=>['Manage members and roles','Clear the approvals queue','Keep insurance current','Review the audit trail'],
            'counterparts'=>['client'=>'Approvals flow through you','firm_admin'=>'Runs practice billing']],
        'admin' => ['label'=>'Administrator','focus'=>'Organisation governance and review.',
            'workspaces'=>['practice','approvals_queue','admin_review'],
            'toolbox'=>['admin_governance','audit_trail_viewer'],
            'kpis'=>['projects','approvals','inbox','invitations'],
            'workflow'=>['Review approvals','Review the audit trail'],
            'counterparts'=>['organisation_admin'=>'Shares governance']],
        'platform_admin' => ['label'=>'Platform Administrator','focus'=>'Professional verification, platform rates and AI review.',
            'workspaces'=>['admin_review','iconography_registry','market_insights'],
            'toolbox'=>['admin_governance','audit_trail_viewer','ai_review_queue','payment_rate_config','user_verification_console','fee_tariff_editor'],
            'kpis'=>['verifications','inbox','projects','toolRuns'],
            'workflow'=>['Review professional registrations','Maintain fee tariffs and payment rates','Clear the AI review queue'],
            'counterparts'=>['architect'=>'Needs verification before joining project teams','engineer'=>'Needs verification before joining project teams','contractor'=>'Needs verification before issuing work']],
    ];

    /** @return list<string> */
    public static function roles(): array { return array_keys(self::ROLES); }

    public static function known(?string $role): bool { return is_string($role) && isset(self::ROLES[$role]); }

    /** @return list<string> */
    public static function workspaces(?string $role, bool $platformAdmin): array
    {
        if (!self::known($role)) return [];
        $ids = array_merge(self::SHARED_WORKSPACES, self::ROLES[$role]['workspaces']);
        if (!$platformAdmin) $ids = array_diff($ids, self::PLATFORM_WORKSPACES);
        else $ids = array_merge($ids, self::PLATFORM_WORKSPACES, self::ROLES['platform_admin']['workspaces']);
        return array_values(array_unique($ids));
    }

    /** @return list<string> */
    public static function toolbox(?string $role, bool $platformAdmin): array
    {
        if (!self::known($role)) return [];
        $ids = self::ROLES[$role]['toolbox'];
        if ($role === 'platform_admin' && !$platformAdmin) $ids = [];
        if (!$platformAdmin) $ids = array_diff($ids, self::PLATFORM_TOOLS);
        else $ids = array_merge($ids, self::ROLES['platform_admin']['toolbox']); // an active platform_admin grant adds the whole platform_admin toolbox (platform tools, admin governance, audit trail viewer) to any profile
        return array_values(array_unique($ids));
    }

    /** Roles whose toolbox lists the tool. @return list<string> */
    public static function rolesForTool(string $toolId): array
    {
        return array_values(array_keys(array_filter(self::ROLES, static fn(array $r): bool => in_array($toolId, $r['toolbox'], true))));
    }
}
