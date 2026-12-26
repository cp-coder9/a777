(function(root){
  'use strict';
  // Governance adapter — professional_directory, team_workspace, admin_review, market_insights.
  // Backed by the real ProjectTeamService, Trust\VerificationService and AnalyticsReportingService.
  // Follows the canonical site-tools.js pattern: scope()/current(), context.write with read-back
  // verify, humanConfirmed guards, never fabricated success.
  const aliases={professional_directory:'professional_directory',team_workspace:'team_workspace',admin_review:'admin_review',market_insights:'market_insights'};
  const unwrap=r=>r?.data??r;
  function create(context){
    function scope(projectRequired){
      const s=context.getState();
      if(!s.ready||!s.session||!s.organisationId)throw Error('Sign in to continue.');
      if(projectRequired&&!/^[a-f0-9]{32}$/i.test(s.selectedProjectId||''))throw Error('Select a project.');
      return {...s};
    }
    function current(s){const now=context.getState();if(!now.ready||!now.session||now.session!==s.session||now.organisationId!==s.organisationId)throw Error('Scope changed; reload this workspace.');}
    const path=(s,name)=>'/projects/'+encodeURIComponent(s.selectedProjectId)+'/'+name;

    // --- Team (professional_directory + team_workspace) ---
    async function listTeam(){
      const s=scope(true);
      const data=unwrap(await context.read(path(s,'team')));current(s);
      const list=Array.isArray(data?.teamMembers)?data.teamMembers:(Array.isArray(data)?data:[]);
      return list.filter(r=>!r.projectId||r.projectId===s.selectedProjectId);
    }
    async function invite({candidateId,candidateEmail,discipline,roleLabel}){
      const s=scope(true);if(s.readOnly)throw Error('Read-only session.');
      if((!candidateId&&!candidateEmail)||!discipline)throw Error('A candidate and discipline are required.');
      const body=candidateId?{candidateId,discipline,roleLabel:roleLabel||discipline}:{candidateEmail,discipline,roleLabel:roleLabel||discipline};
      const saved=unwrap(await context.write(path(s,'team'),body,{readBackPath:path(s,'team')}));current(s);
      const list=await listTeam();current(s);
      const rec=list.find(r=>r.id===saved?.id||(candidateId&&r.userId===candidateId));
      if(!rec)throw Error('Invitation persistence not verified; refresh before retrying.');return rec;
    }
    async function pendingInvitations(){
      const data=unwrap(await context.read('/team-invitations'));
      return Array.isArray(data?.invitations)?data.invitations:(Array.isArray(data)?data:[]);
    }
    async function acceptInvitation(id){
      if(!id)throw Error('An invitation is required.');
      // An accepted invitation leaves the invitee's pending list and makes them a member of the inviting organisation,
      // so the read-back is: the invitation is gone from /team-invitations and /session lists that organisation.
      const before=await pendingInvitations();const invitation=before.find(i=>i.id===id);if(!invitation)throw Error('That invitation is no longer pending.');
      const api=new root.ArchitexApi.ApiClient();
      const own=unwrap(await api.get('/session'));api.setCsrf(own?.csrfToken);
      const saved=unwrap(await api.post('/team-invitations/'+encodeURIComponent(id)+'/accept',{}));
      const after=await pendingInvitations();if(after.some(i=>i.id===id))throw Error('The invitation is still pending; acceptance was not confirmed.');
      const session=unwrap(await api.get('/session'));
      if(!(session?.memberships||[]).some(m=>m.organisationId===invitation.organisationId))throw Error('Accepted, but the project organisation is not on your session yet. Refresh.');
      return {...saved,organisationId:invitation.organisationId,projectId:invitation.projectId};
    }
    async function removeMember(teamMemberId,reason){
      const s=scope(true);if(s.readOnly)throw Error('Read-only session.');
      if(!reason||!String(reason).trim())throw Error('A removal reason is required.');
      await context.write('/projects/'+encodeURIComponent(s.selectedProjectId)+'/team/'+encodeURIComponent(teamMemberId),{reason:String(reason).trim(),humanConfirmed:true},{method:'DELETE',readBackPath:path(s,'team')});current(s);
      return true;
    }
    // --- Directory verification (professional_directory + admin_review) ---
    async function searchDirectory(profession,serviceArea){
      const s=scope(false);
      const q=[];if(profession)q.push('profession='+encodeURIComponent(profession));if(serviceArea)q.push('serviceArea='+encodeURIComponent(serviceArea));
      return unwrap(await context.read('/directory/search'+(q.length?'?'+q.join('&'):'')));
    }
    async function saveProfile({serviceAreas,directoryVisible}){
      const s=scope(false);if(s.readOnly)throw Error('Read-only session.');
      return unwrap(await context.write('/professional-profile',{serviceAreas:serviceAreas??[],directoryVisible:directoryVisible===true,humanConfirmed:true},{readBackPath:'/professional-profile'}));
    }
    async function submitVerification({kind='professional_registration',grade,registrationBody,registrationNumber,purpose,expiresOn,evidenceFileId,consentGiven,retentionUntil}={}){
      const s=scope(false);if(s.readOnly)throw Error('Read-only session.');
      if(consentGiven!==true)throw Error('Explicit consent is required before submitting a verification.');
      if(!['self_declared','document_uploaded'].includes(grade))throw Error('A valid grade (self_declared or document_uploaded) is required.');
      if(!['SACAP','ECSA','SACQSP','SACLAP','SACPCMP'].includes(String(registrationBody).toUpperCase()))throw Error('A recognised professional body is required (SACAP, ECSA, SACQSP, SACLAP, SACPCMP).');
      if(!purpose||!String(purpose).trim())throw Error('A POPIA purpose is required.');
      if(!retentionUntil)throw Error('A retention date is required.');
      return unwrap(await context.write('/verifications',{kind,grade,registrationBody:String(registrationBody).toUpperCase(),registrationNumber:registrationNumber||null,purpose:String(purpose).trim(),expiresOn:expiresOn||null,evidenceFileId:evidenceFileId||null,consentGiven:true,retentionUntil},{readBackPath:'/verification-review-queue'}));
    }
    function reviewer(){const s=scope(false),member=s.session.memberships?.find(m=>m.organisationId===s.organisationId);if(!['owner','admin'].includes(member?.role)||(member.status&&member.status!=='active'))throw Error('An active owner or admin membership is required.');return s;}
    function verificationRows(value){const rows=unwrap(value);if(!Array.isArray(rows))throw Error('Invalid verification readback.');return rows;}
    async function reviewQueue(){const s=reviewer();const rows=verificationRows(await context.read('/verification-review-queue'));current(s);return rows;}
    async function ownVerifications(){const s=scope(false);const rows=verificationRows(await context.read('/verifications'));current(s);return rows;}
    let reviewing=false;
    async function reviewVerification(verificationId,decision,{provider,providerReference,note,humanConfirmed}={}){
      const s=reviewer();if(s.readOnly)throw Error('Read-only session.');
      if(!/^[a-f0-9]{32}$/i.test(verificationId||''))throw Error('Select a real verification record.');
      if(humanConfirmed!==true)throw Error('Explicit human confirmation is required.');
      if(!note?.trim())throw Error('A review reason is required.');
      if(!['manually_reviewed','externally_verified','rejected'].includes(decision))throw Error('A valid decision is required.');
      if(decision==='externally_verified'&&(!provider?.trim()||!providerReference?.trim()))throw Error('External verification requires a real provider and provider reference.');
      if(reviewing)throw Error('A review is already pending.');reviewing=true;
      try{
        const queue=await reviewQueue();current(s);if(!queue.some(r=>r.id===verificationId))throw Error('Selected verification is no longer in the review queue.');
        const saved=unwrap(await context.write('/verifications/'+verificationId+'/review',{decision,provider:provider?.trim()||null,providerReference:providerReference?.trim()||null,note:note.trim(),humanConfirmed:true},{projectScoped:false,readBackPath:'/verification-review-queue',readBackAbsentId:verificationId}));current(s);
        const remaining=await reviewQueue();current(s);
        if(saved?.id!==verificationId||saved.grade!==decision||remaining.some(r=>r.id===verificationId))throw Error('Review readback not verified; the decision receipt mismatched or the record is still queued. Refresh before retrying.');
        await ownVerifications();current(s);return saved;
      }finally{reviewing=false;}
    }
    // --- Analytics (market_insights) ---
    async function analyticsWorkspace(){const s=scope(true);return unwrap(await context.read(path(s,'analytics-workspace')));}
    async function refreshKpis({asOf}={}){
      const s=scope(true);if(s.readOnly)throw Error('Read-only session.');
      const body={asOf:asOf||new Date().toISOString().slice(0,10)};
      return unwrap(await context.write(path(s,'analytics/kpis/refresh'),body,{readBackPath:path(s,'analytics-workspace')}));
    }
    async function createAlertRule(rule){
      const s=scope(true);if(s.readOnly)throw Error('Read-only session.');
      const body={name:rule.name,recordType:rule.recordType,payloadPath:rule.payloadPath,operator:rule.operator,comparisonValue:rule.comparisonValue,severity:rule.severity||'medium',recipientRole:rule.recipientRole||'owner',throttleMinutes:rule.throttleMinutes??60};
      return unwrap(await context.write(path(s,'analytics/alert-rules'),body,{readBackPath:path(s,'analytics-workspace')}));
    }
    return {scope,current,listTeam,invite,pendingInvitations,acceptInvitation,removeMember,searchDirectory,saveProfile,submitVerification,reviewQueue,ownVerifications,reviewVerification,analyticsWorkspace,refreshKpis,createAlertRule};
  }
  root.V1CloneGovernanceAdapter={create,aliases};
})(window);
