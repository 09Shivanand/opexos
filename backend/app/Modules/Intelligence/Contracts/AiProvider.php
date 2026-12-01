<?php

namespace App\Modules\Intelligence\Contracts;

use App\Modules\Intelligence\Support\AiRequest;
use App\Modules\Intelligence\Support\AiResponse;

/**
 * A language-model provider. Drivers translate an AiRequest into their own API and back;
 * no provider SDK type escapes a driver. Transport failures throw AiProviderException.
 */
interface AiProvider
{
    public function name(): string;

    public function model(): string;

    public function complete(AiRequest $request): AiResponse;
}
