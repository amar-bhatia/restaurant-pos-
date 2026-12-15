<?php

namespace Modules\Billing\Services;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A billing rule was broken (table busy, bill already settled…). The message is shown to staff as is. */
class BillingException extends DomainException
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 422)
            : back()->with('error', $this->getMessage());
    }
}
