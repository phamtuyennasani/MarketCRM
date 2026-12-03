<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Data;

use App\Support\Decimal\UnitPrice;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use OverflowException;

final class LotCostData
{
    /**
     * @param  array<string,mixed>  $input
     * @return array{site_id:string,version:int,unit_cost:string,reason:string}
     */
    public static function command(array $input): array
    {
        foreach (array_keys($input) as $key) {
            if (! in_array($key, ['site_id', 'version', 'unit_cost', 'reason'], true)) {
                throw ValidationException::withMessages([$key => 'Trường không thuộc lệnh chốt giá lô.']);
            }
        }
        $data = Validator::make($input, ['site_id' => ['required', 'uuid', 'exists:sites,id'], 'version' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'unit_cost' => ['required', 'string'], 'reason' => ['required', 'string', 'max:500', 'regex:/\\S/u']])->validate();
        try {
            $cost = UnitPrice::of($data['unit_cost']);
            if ($cost->isNegative()) {
                throw new InvalidArgumentException;
            }
        } catch (InvalidArgumentException|OverflowException) {
            throw ValidationException::withMessages(['unit_cost' => 'Giá phải là chuỗi thập phân không âm, tối đa 4 số lẻ và trong giới hạn lưu.']);
        }

        return ['site_id' => $data['site_id'], 'version' => (int) $data['version'], 'unit_cost' => $cost->toString(), 'reason' => $data['reason']];
    }
}
