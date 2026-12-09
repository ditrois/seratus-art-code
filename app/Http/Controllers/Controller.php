<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    protected function operationFailed(\Throwable $exception)
    {
        if ($exception instanceof \Illuminate\Auth\Access\AuthorizationException
            || $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            throw $exception;
        }
        // Never return SQL, credentials, file paths, input or exception messages.
        $reference = (string) \Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\Log::warning('Application operation failed', [
            'reference' => $reference,
            'exception_class' => get_class($exception),
        ]);

        return back()->with('error', __('app.label.operation_failed', ['reference' => $reference]));
    }
}
