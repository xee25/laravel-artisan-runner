<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Requests;

// Any runner user may stop any seed run, as any of them may open it from the shared history.
class CancelArtisanRunRequest extends ShowArtisanRunnerRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [];
    }
}
