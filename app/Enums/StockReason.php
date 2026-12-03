<?php

namespace App\Enums;

enum StockReason: string
{
    case Sale = 'sale';
    case Void = 'void';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case TransferCancel = 'transfer_cancel';
    case Adjustment = 'adjustment';
    case PaperSale = 'paper_sale';
    case ReturnGood = 'return_good';
    case ReturnDamaged = 'return_damaged';
}
