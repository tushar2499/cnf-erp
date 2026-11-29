<?php

namespace App\Http\Middleware;

use App\Services\ActivityLogService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Guards the /api import routes. They have no session, so the caller sends HTTP Basic
 * credentials (username and password) with each request. Only an active super user passes.
 */
class AuthenticateImportRequest
{
    public function __construct(private ActivityLogService $activityLogService) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            try {
                Auth::onceBasic('username', ['is_active' => true]);
            } catch (UnauthorizedHttpException $exception) {
                if (filled($request->getUser())) {
                    $this->activityLogService->logFailedLogin($request->getUser());
                }

                throw $exception;
            }
        }

        abort_unless((bool) $request->user()?->is_super, 403, 'Only a super user can run imports.');

        return $next($request);
    }
}
