<?php

namespace App\Support;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;

/**
 * CWC code and Lynk ID from the warehouse master, for rows that only carry a
 * warehouse code and name. Code wins; name is used when the code gives no value.
 */
class WarehouseExternalIds
{
    /** @var array<string, Warehouse> */
    private array $byCode = [];

    /** @var array<string, Warehouse> */
    private array $byName = [];

    /** @param  iterable<object>  $rows  Rows with warehouse_code and warehouse. */
    public static function forRows(iterable $rows): self
    {
        $codes = [];
        $names = [];
        foreach ($rows as $row) {
            if (($code = self::normalizeCode($row->warehouse_code)) !== '') {
                $codes[$code] = $code;
            }
            if (($name = trim((string) $row->warehouse)) !== '') {
                $names[$name] = $name;
            }
        }
        // Numeric-looking array keys become ints, so bind the values instead.
        $codes = array_values($codes);
        $names = array_values($names);

        $ids = new self;
        if ($codes === [] && $names === []) {
            return $ids;
        }

        $warehouses = Warehouse::query()
            ->where(function (Builder $query) use ($codes, $names) {
                if ($codes !== []) {
                    $query->orWhereRaw(
                        "UPPER(REPLACE(TRIM(warehouse_code), '-', '')) IN (".implode(',', array_fill(0, count($codes), '?')).')',
                        $codes
                    );
                }
                if ($names !== []) {
                    $query->orWhereIn('warehouse_name', $names);
                }
            })
            ->get(['warehouse_code', 'warehouse_name', 'cwc_code', 'lynk_id']);

        foreach ($warehouses as $warehouse) {
            if (($code = self::normalizeCode($warehouse->warehouse_code)) !== '') {
                $ids->byCode[$code] = $warehouse;
            }
            $ids->byName[self::normalizeName($warehouse->warehouse_name)] = $warehouse;
        }

        return $ids;
    }

    /** @return array{cwcCode: mixed, lynkId: mixed} */
    public function find(?string $code, ?string $name): array
    {
        $code = self::normalizeCode($code);
        $byCode = $code !== '' ? ($this->byCode[$code] ?? null) : null;
        $byName = $this->byName[self::normalizeName($name)] ?? null;

        return [
            'cwcCode' => $byCode?->cwc_code ?? $byName?->cwc_code,
            'lynkId' => $byCode?->lynk_id ?? $byName?->lynk_id,
        ];
    }

    private static function normalizeCode(?string $code): string
    {
        return strtoupper(str_replace('-', '', trim((string) $code)));
    }

    private static function normalizeName(?string $name): string
    {
        return strtolower(trim((string) $name));
    }
}
