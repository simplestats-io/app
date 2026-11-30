<?php

namespace App\Http\Controllers;

use App\Services\LifecycleMailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LifecycleMailClickController extends Controller
{
    /**
     * The uuid stays a plain string: route model binding would apply the team scope
     * of a signed-in user. The signature covers `url`, so this is no open redirect.
     */
    public function show(Request $request, string $lifecycleMail, LifecycleMailService $lifecycleMails): RedirectResponse
    {
        if ($request->isMethod('GET')) {
            $lifecycleMails->recordClick($lifecycleMail, $request->userAgent());
        }

        return redirect()->away($request->query('url'));
    }
}
