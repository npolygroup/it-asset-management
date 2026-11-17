<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    public const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    /** Rows per page from ?per_page=, limited to the allowed options. */
    protected function perPage(Request $request, int $default = 20): int
    {
        $value = (int) $request->query('per_page', $default);

        return in_array($value, self::PER_PAGE_OPTIONS, true) ? $value : $default;
    }

    /**
     * After a successful save: JSON for modal forms (they navigate and show the
     * message as a toast), a redirect with a flash message for normal forms.
     */
    protected function saved(Request $request, string $redirect, string $message, int $status = 200): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['redirect' => $redirect, 'message' => $message], $status)
            : redirect($redirect)->with('success', $message);
    }
}
