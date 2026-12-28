<?php

namespace App\Support;

use App\Models\Link;
use Hop\Safety\LinkSafety;
use Illuminate\Validation\Validator;

/**
 * The last look before a link is saved: every address in Link::destinations() against the rules inside the app and the
 * block list. The fields have their own, fuller checks with better words; this one is for an address they miss.
 */
final class DestinationCheck
{
    /** @param  array<string, mixed>  $input  the tidied input, with the destination in target_url */
    public static function refuse(Validator $validator, array $input): void
    {
        $link = (new Link)->forceFill([
            'target_url' => $input['target_url'] ?? null, 'fallback_url' => $input['fallback_url'] ?? null,
            ...LinkRouting::columns($input), ...DeepLinks::columns($input), ...WhatsAppRotator::columns($input),
        ]);
        foreach ($link->destinations() as $field => $url) {
            if (! $validator->errors()->has($field) && array_intersect(app(LinkSafety::class)->assess($url)['signals'], config('safety.block_categories', [])) !== []) {
                $validator->errors()->add($field, __('This destination is not allowed due to our security policy.'));
            }
        }
    }
}
