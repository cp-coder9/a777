-- architex:migration-mode=ddl
-- A client or a supplier is not a registered profession: the project owner can invite them to a project team
-- without a professional registration. They hold grade 'not_required'; every other role still needs
-- manually_reviewed or externally_verified (ProjectTeamService::REGISTRATION_NOT_REQUIRED).
ALTER TABLE project_team_members MODIFY verification_grade ENUM('manually_reviewed','externally_verified','not_required') NOT NULL;
