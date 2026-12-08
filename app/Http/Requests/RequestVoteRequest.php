<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\PaymentChannel;
use App\Domain\StoryOption;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RequestVoteRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'option' => ['required', Rule::in(StoryOption::KEYS)],
            'channel' => ['required', Rule::in(['qr', 'push', 'link'])],
            'phone' => ['required_if:channel,push', 'nullable', 'string', 'max:20'],
            'wish' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function channel(): PaymentChannel
    {
        return match ($this->string('channel')->toString()) {
            'push' => PaymentChannel::CodiPush,
            'link' => PaymentChannel::PaymentLink,
            default => PaymentChannel::CodiQr,
        };
    }
}
