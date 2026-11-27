<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Every stock change goes through here: the item row is locked, stock is changed and a
 * movement with the new stock is written in one transaction, so two people using the last
 * ONU at the same moment cannot both get it.
 */
class InventoryService
{
    /** Investment "type" used for each inventory category (matches the types already used on Investments). */
    public const INVESTMENT_TYPES = [
        'cable'     => 'Fiber',
        'onu'       => 'Hardware',
        'router'    => 'Hardware',
        'connector' => 'Hardware',
        'splitter'  => 'Splitter/TJ',
        'tool'      => 'Tools',
        'other'     => 'Supplies',
    ];

    /** Marker at the start of an investment's description that links it to its stock-in row. */
    public static function investmentMarker(int $movementId): string
    {
        return "[inventory:{$movementId}]";
    }

    /**
     * Bought / received stock. With $asInvestment the purchase value (qty × unit cost)
     * is also saved as an Investment, in the same transaction.
     */
    public function stockIn(InventoryItem $item, float $qty, ?float $unitCost = null, ?string $note = null, bool $asInvestment = false): InventoryMovement
    {
        $this->assertPositive($qty);
        if ($asInvestment && !($unitCost > 0)) {
            throw new InvalidArgumentException('Type the price per unit to add the value to investments.');
        }

        return DB::transaction(function () use ($item, $qty, $unitCost, $note, $asInvestment) {
            $move = $this->move($item, 'in', $qty, ['unit_cost' => $unitCost, 'note' => $note], function (InventoryItem $locked) use ($unitCost) {
                if ($unitCost !== null) {
                    $locked->unit_cost = $unitCost;
                }
            });

            if ($asInvestment) {
                $fresh = $move->item;
                $value = (int) round($qty * $unitCost);
                $investment = \App\Models\Investment::create([
                    'type'        => self::INVESTMENT_TYPES[$fresh->category] ?? 'Supplies',
                    'purpose'     => InventoryItem::qty($qty) . " {$fresh->unit} {$fresh->name}",
                    'amount'      => $value,
                    'invested_by' => $move->performed_by,
                    'description' => self::investmentMarker($move->id) . ' Inventory stock in: '
                        . InventoryItem::qty($qty) . " {$fresh->unit} × ৳" . number_format($unitCost, 2)
                        . ($note ? " — {$note}" : ''),
                ]);
                $move->setRelation('investment', $investment);
            }

            return $move;
        });
    }

    /** The investment made from this stock-in row, if any. */
    public function investmentFor(InventoryMovement $move): ?\App\Models\Investment
    {
        return \App\Models\Investment::where('description', 'like', self::investmentMarker($move->id) . '%')->first();
    }

    /** Set stock to what was counted on the shelf. */
    public function adjustTo(InventoryItem $item, float $counted, ?string $note = null): ?InventoryMovement
    {
        if ($counted < 0) {
            throw new InvalidArgumentException('The counted stock cannot be below zero.');
        }

        return DB::transaction(function () use ($item, $counted, $note) {
            $locked = InventoryItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $diff = round($counted - $locked->stock, 2);
            if (abs($diff) < 0.005) {
                return null;
            }

            return $this->write($locked, 'adjust', $diff, ['note' => $note ?: 'Stock count']);
        });
    }

    /** Supplies used on a ticket (taken out of stock). */
    public function useOnTicket(Ticket $ticket, InventoryItem $item, float $qty, ?string $note = null): InventoryMovement
    {
        $this->assertPositive($qty);

        return DB::transaction(function () use ($ticket, $item, $qty, $note) {
            $locked = InventoryItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if (!$locked->is_active) {
                throw new RuntimeException("{$locked->name} is switched off in the inventory.");
            }
            if ($qty - $locked->stock > 0.005) {
                throw new RuntimeException(
                    "Only {$locked->stockLabel()} of {$locked->name} in stock. Add the new stock in Inventory first."
                );
            }

            return $this->write($locked, 'used', -$qty, [
                'ticket_id'     => $ticket->id,
                'client_id'     => $ticket->client_id,
                'technician_id' => $ticket->technician_id,
                'unit_cost'     => $locked->unit_cost,
                'note'          => $note,
            ]);
        });
    }

    /** Undo a "used" row (wrong item / not needed after all): the quantity goes back into stock. */
    public function returnUse(InventoryMovement $use, ?string $note = null): InventoryMovement
    {
        if ($use->type !== 'used') {
            throw new InvalidArgumentException('Only used supplies can be returned.');
        }

        return DB::transaction(function () use ($use, $note) {
            if (InventoryMovement::where('reverses_id', $use->id)->lockForUpdate()->exists()) {
                throw new RuntimeException('This was already returned.');
            }
            $locked = InventoryItem::withTrashed()->whereKey($use->inventory_item_id)->lockForUpdate()->firstOrFail();

            return $this->write($locked, 'returned', abs($use->quantity), [
                'ticket_id'     => $use->ticket_id,
                'client_id'     => $use->client_id,
                'technician_id' => $use->technician_id,
                'reverses_id'   => $use->id,
                'note'          => $note ?: 'Returned to stock',
            ]);
        });
    }

    private function move(InventoryItem $item, string $type, float $qty, array $extra, ?callable $touch = null): InventoryMovement
    {
        return DB::transaction(function () use ($item, $type, $qty, $extra, $touch) {
            $locked = InventoryItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($touch) {
                $touch($locked);
            }

            return $this->write($locked, $type, $qty, $extra);
        });
    }

    private function write(InventoryItem $locked, string $type, float $signedQty, array $extra): InventoryMovement
    {
        $locked->stock = round($locked->stock + $signedQty, 2);
        $locked->save();

        return InventoryMovement::create(array_merge([
            'inventory_item_id' => $locked->id,
            'type'              => $type,
            'quantity'          => round($signedQty, 2),
            'stock_after'       => $locked->stock,
            'performed_by'      => auth()->check() ? auth()->user()->name : 'System',
        ], $extra));
    }

    private function assertPositive(float $qty): void
    {
        if (!($qty > 0)) {
            throw new InvalidArgumentException('The quantity must be more than zero.');
        }
    }
}
