<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProtectStaging
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(app()->environment('recovery'), 503);

        if (! app()->environment('staging')) {
            return $next($request);
        }

        $digest = config('resume-studio.staging_access_sha256');
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];
        if (config('app.debug') || ! is_string($digest) || preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1) {
            return response('Staging is unavailable.', 503, $headers);
        }

        if (! $request->isSecure()) {
            return response('HTTPS is required.', 403, $headers);
        }

        if ($request->getUser() !== 'staging' || ! hash_equals($digest, hash('sha256', $request->getPassword() ?? ''))) {
            return response('Staging access required.', 401, $headers + ['WWW-Authenticate' => 'Basic realm="Resume Studio Staging"']);
        }

        $response = $next($request);
        $response->headers->add($headers);

        return $response;
    }
}
