<?php
declare(strict_types=1);

namespace Architex\Http\Middleware;

use Architex\Http\Request;
use Architex\Http\Response;
use Architex\Platform\Authorization\ProjectAccessService;
use Architex\Platform\Identity\AuthenticatedIdentity;

/**
 * One project-access check for every route (ARC-2), run by the Router after it has matched the
 * route and pulled out the path parameters, so no individual route can forget it.
 *
 * For organisation members and viewers it finds every project the request touches:
 *  - a {projectId} path parameter, a projectId query parameter or a projectId JSON body field;
 *  - any other {...Id} path parameter that is a project-scoped record (document, package, run ...).
 * If the user cannot access any one of them the request gets the same 404 a missing project gets,
 * so it does not reveal that the project exists.
 */
final class ProjectAccessGuard
{
    /** Routes a non-member must reach to join a project. */
    private const EXEMPT_PREFIXES = ['/api/v1/team-invitations'];

    public function __construct(private readonly ProjectAccessService $access) {}

    /** @param array<string,string> $pathParameters */
    public function check(Request $request, array $pathParameters): ?Response
    {
        $organisationId = $request->attribute('organisationId');
        $role = $request->attribute('role');
        $identity = $request->attribute('identity');
        if (!is_string($organisationId) || !is_string($role) || !$identity instanceof AuthenticatedIdentity) return null;
        if ($this->access->hasOrganisationWideAccess($role)) return null;
        foreach (self::EXEMPT_PREFIXES as $prefix) {
            if (str_starts_with($request->path(), $prefix)) return null;
        }
        if ($request->method() === 'POST' && rtrim($request->path(), '/') === '/api/v1/projects' && $this->access->isProjectTeamGuest($organisationId, $identity->userId)) {
            return Response::error(403, 'project_team_guest_cannot_create_projects', 'Project team members from other organisations cannot create projects here.');
        }

        $projects = [];
        $resources = [];
        foreach ($pathParameters as $name => $value) {
            if (!self::isId($value)) continue;
            if ($name === 'projectId') $projects[] = strtolower($value);
            elseif ($name !== 'userId' && $name !== 'token' && (str_ends_with($name, 'Id') || $name === 'id')) $resources[] = strtolower($value);
        }
        $query = $request->query('projectId');
        if (is_string($query) && self::isId($query)) $projects[] = strtolower($query);
        $body = $this->jsonBody($request);
        foreach ([$body, is_array($body['assignment'] ?? null) ? $body['assignment'] : []] as $scope) {
            foreach (['projectId','project_id'] as $field) {
                if (isset($scope[$field]) && is_string($scope[$field]) && self::isId($scope[$field])) $projects[] = strtolower($scope[$field]);
            }
        }
        foreach ($resources as $resourceId) {
            $owner = $this->access->projectOfResource($organisationId, $resourceId);
            if ($owner !== null) $projects[] = $owner;
        }
        foreach (array_unique($projects) as $projectId) {
            if (!$this->access->canAccess($organisationId, $identity->userId, $role, $projectId)) {
                return Response::error(404, 'project_not_found', 'Project not found.');
            }
        }
        return null;
    }

    /**
     * Second half of ARC-2 for org-wide list endpoints (meetings, transmittals, proposals, inbox ...):
     * for members and viewers, drop every list item that names a project they cannot access.
     * Items with no project reference are left alone.
     */
    public function filter(Request $request, Response $response): Response
    {
        if ($response->status() !== 200 || !$response->isJson()) return $response;
        $organisationId = $request->attribute('organisationId');
        $role = $request->attribute('role');
        $identity = $request->attribute('identity');
        if (!is_string($organisationId) || !is_string($role) || !$identity instanceof AuthenticatedIdentity) return $response;
        if ($this->access->hasOrganisationWideAccess($role)) return $response;
        $data = $response->data();
        if (!is_array($data)) return $response;
        $allowed = array_fill_keys($this->access->accessibleProjectIds($organisationId, $identity->userId), true);
        $filtered = $this->prune($data, $allowed, 0);
        return $filtered === $data ? $response : $response->withData($filtered);
    }

    /** @param array<mixed> $node @param array<string,true> $allowed @return array<mixed> */
    private function prune(array $node, array $allowed, int $depth): array
    {
        if ($depth > 4) return $node;
        $isList = array_is_list($node);
        $out = [];
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                if ($isList && !$this->itemAllowed($value, $allowed)) continue;
                $value = $this->prune($value, $allowed, $depth + 1);
            }
            if ($isList) $out[] = $value; else $out[$key] = $value;
        }
        return $out;
    }

    /** @param array<mixed> $item @param array<string,true> $allowed */
    private function itemAllowed(array $item, array $allowed): bool
    {
        foreach (['projectId','project_id'] as $field) {
            $value = $item[$field] ?? null;
            if (is_string($value) && self::isId($value) && !isset($allowed[strtolower($value)])) return false;
        }
        return true;
    }

    private static function isId(string $value): bool
    {
        return preg_match('/\A[a-f0-9]{32}\z/i', $value) === 1;
    }

    /** @return array<string,mixed> */
    private function jsonBody(Request $request): array
    {
        if (!in_array($request->method(), ['POST','PUT','PATCH','DELETE'], true)) return [];
        try {
            $body = $request->jsonBody();
        } catch (\Throwable) {
            return [];
        }
        return is_array($body) ? $body : [];
    }
}
