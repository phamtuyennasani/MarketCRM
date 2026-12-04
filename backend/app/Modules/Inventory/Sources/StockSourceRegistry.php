<?php

namespace App\Modules\Inventory\Sources;

use App\Support\Errors\DomainError;
use LogicException;

final class StockSourceRegistry
{
    /** @var array<string, StockSourceResolver> */
    private array $resolvers;

    public function __construct(OpeningStockSourceResolver $opening, GoodsReceiptStockSourceResolver $receipts, SaleStockSourceResolver $sales,
        ConditionChangeStockSourceResolver $conditions, WasteDocumentStockSourceResolver $waste,
        CountWasteStockSourceResolver $countWaste, CountAdjustmentStockSourceResolver $countAdjustments,
        SaleVoidStockSourceResolver $voids, SaleReturnStockSourceResolver $returns, SaleReturnWasteStockSourceResolver $returnWaste,
        AdminStockAdjustmentStockSourceResolver $adminAdjustments,
        TransferDispatchStockSourceResolver $dispatches, TransferReceiptStockSourceResolver $transferReceipts, TransferTransitWasteStockSourceResolver $transitWaste,
        TransferReturnReceiptStockSourceResolver $returnReceipts, TransferCompensationStockSourceResolver $compensations)
    {
        $this->resolvers = ['OPENING' => $opening, 'GOODS_RECEIPT' => $receipts, 'SALE' => $sales,
            'STOCK_CONDITION_CHANGE' => $conditions, 'WASTE_DOCUMENT' => $waste,
            'STOCK_COUNT_WASTE' => $countWaste, 'STOCK_COUNT_ADJUSTMENT' => $countAdjustments,
            'ADMIN_STOCK_ADJUSTMENT' => $adminAdjustments,
            'SALE_CORRECTION' => $voids, 'SALE_RETURN' => $returns, 'SALE_RETURN_WASTE' => $returnWaste,
            'TRANSFER' => $dispatches, 'TRANSFER_RECEIPT' => $transferReceipts, 'TRANSFER_TRANSIT_WASTE' => $transitWaste,
            'TRANSFER_RETURN_RECEIPT' => $returnReceipts, 'TRANSFER_COMPENSATION_POSTING' => $compensations];
    }

    public function register(string $sourceType, StockSourceResolver $resolver): void
    {
        if (isset($this->resolvers[$sourceType])) {
            throw new LogicException('A stock source resolver is already registered for '.$sourceType.'.');
        }
        $this->resolvers[$sourceType] = $resolver;
    }

    public function resolve(string $sourceType): StockSourceResolver
    {
        return $this->resolvers[$sourceType] ?? throw new DomainError('STOCK_SOURCE_UNSUPPORTED', 'Loại chứng từ nguồn chưa được hỗ trợ.');
    }
}
