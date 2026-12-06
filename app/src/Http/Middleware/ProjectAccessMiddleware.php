<?php
declare(strict_types=1);

namespace Architex\Http\Middleware;

use Architex\Http\Middleware;
use Architex\Http\Request;
use Architex\Http\Response;
use Architex\Platform\Authorization\ProjectAccessPolicy;
use Architex\Platform\Identity\AuthenticatedIdentity;
use Closure;

/**
 * ARC-2: applies ProjectAccessPolicy to every /api/v1/projects/{projectId}/... route (read, write,
 * files, records, search, Wingman) before any controller runs. Unreachable projects answer 404, the
 * same as a project that does not exist, so the response does not reveal which projects exist.
 */
final readonly class ProjectAccessMiddleware implements Middleware
{
    public function __construct(private ProjectAccessPolicy $policy) {}

    public function process(Request $request, Closure $next): Response
    {
        if (preg_match('#\A/api/v1/projects/([^/]+)(?:/|\z)#', $request->path(), $match) !== 1) {
            return $next($request);
        }
        $projectId = rawurldecode($match[1]);
        if (preg_match('/\A[a-f0-9]{32}\z/i', $projectId) !== 1) {
            // Not a project id (e.g. a fixed sub-route); leave it to the router.
            return $next($request);
        }
        $identity = $request->attribute('identity');
        $organisationId = $request->attribute('organisationId');
        if (!$identity instanceof AuthenticatedIdentity || !is_string($organisationId)) {
            // Route-level middleware answers 401/404 for missing session or organisation context.
            return $next($request);
        }
        if (!$this->policy->allows($organisationId, $projectId, $identity->userId)) {
            return Response::error(404, 'not_found', 'Project not found.');
        }
        return $next($request);
    }
}
