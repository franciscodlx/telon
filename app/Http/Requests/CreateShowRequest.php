<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Show;
use Illuminate\Foundation\Http\FormRequest;

final class CreateShowRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'premise' => ['required', 'string', 'min:10', 'max:1000'],
            'votePrice' => ['required', 'numeric', 'min:1', 'max:1000'],
            'maxChapters' => ['required', 'integer', 'min:'.Show::MIN_CHAPTERS, 'max:'.Show::MAX_CHAPTERS],
            'voteSeconds' => ['nullable', 'integer', 'min:15', 'max:3600'],
            'goal' => ['nullable', 'numeric', 'min:1', 'max:100000'],
        ];
    }
}
