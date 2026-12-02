<?php

namespace App\Console\Commands;

use Brick\Math\BigDecimal;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use LogicException;
use Throwable;

class ReconcileInventory extends Command
{
    protected $signature = 'crm:reconcile-inventory';

    protected $description = 'Đối chiếu sổ kho và số dư trong cùng snapshot chỉ đọc';

    public function handle(DatabaseManager $database): int
    {
        $report = $database->connection('mysql_report');
        if ($report->getDatabaseName() !== $database->connection()->getDatabaseName()) {
            throw new LogicException('Inventory reconciliation must read the same database as inventory writes.');
        }
        $pdo = $report->getPdo();
        if ($report->transactionLevel() !== 0 || $pdo->inTransaction()) {
            throw new LogicException('Inventory reconciliation must own a separate read snapshot.');
        }
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try {
            $ledger = $report->table('stock_movements')->selectRaw('location_id, lot_id, `condition`, SUM(qty_delta) AS ledger_qty, COUNT(*) AS movement_count')->groupBy('location_id', 'lot_id', 'condition');
            $keys = $report->table('stock_movements')->select('location_id', 'lot_id', 'condition')
                ->union($report->table('stock_balances')->select('location_id', 'lot_id', 'condition'));
            $mismatches = $report->query()->fromSub($keys, 'stock_keys')->leftJoinSub($ledger, 'ledger', function ($join): void {
                $join->on('ledger.location_id', '=', 'stock_keys.location_id')->on('ledger.lot_id', '=', 'stock_keys.lot_id')->on('ledger.condition', '=', 'stock_keys.condition');
            })->leftJoin('stock_balances as balances', function ($join): void {
                $join->on('balances.location_id', '=', 'stock_keys.location_id')->on('balances.lot_id', '=', 'stock_keys.lot_id')->on('balances.condition', '=', 'stock_keys.condition');
            })->selectRaw("stock_keys.location_id, stock_keys.lot_id, stock_keys.`condition`, COALESCE(ledger.ledger_qty, '0.000') AS ledger_qty, COALESCE(balances.qty, '0.000') AS balance_qty, ledger.movement_count, balances.id AS balance_id")
                ->where(fn ($query) => $query->whereNull('ledger.movement_count')->orWhereNull('balances.id')->orWhereColumn('ledger.ledger_qty', '<>', 'balances.qty'))
                ->orderBy('stock_keys.location_id')->orderBy('stock_keys.lot_id')->orderBy('stock_keys.condition')->get();
            $pdo->commit();
        } catch (Throwable $exception) {
            try {
                $pdo->rollBack();
            } catch (Throwable) {
                $database->purge('mysql_report');
            }
            throw $exception;
        }
        if ($mismatches->isEmpty()) {
            $this->info('Kho khớp sổ: không có sai lệch.');

            return self::SUCCESS;
        }
        $this->error('Phát hiện '.$mismatches->count().' sai lệch kho. Lệnh chỉ đọc và không sửa số dư.');
        $this->table(['location_id', 'lot_id', 'condition', 'ledger_qty', 'balance_qty', 'reason'], $mismatches->map(fn ($row) => [
            $row->location_id, $row->lot_id, $row->condition, (string) BigDecimal::of($row->ledger_qty)->toScale(3),
            (string) BigDecimal::of($row->balance_qty)->toScale(3),
            $row->movement_count === null ? 'MISSING_LEDGER' : ($row->balance_id === null ? 'MISSING_BALANCE' : 'QUANTITY_MISMATCH'),
        ])->all());

        return self::FAILURE;
    }
}
