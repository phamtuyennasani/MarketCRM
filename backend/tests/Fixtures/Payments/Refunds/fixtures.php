<?php

declare(strict_types=1);

$id = static fn (int $n): string => sprintf('10000000-0000-4000-8000-%012d', $n);
$resolution = [
    'source' => ['id' => $id(101), 'site_id' => $id(1), 'sale_id' => $id(10), 'kind' => 'RETURN', 'status' => 'PENDING_REVIEW', 'value' => '400000', 'unresolved_value' => '400000', 'version' => 1, 'expected_version' => 1],
    'sale' => ['id' => $id(10), 'site_id' => $id(1), 'kind' => 'WHOLESALE', 'customer_id' => $id(2), 'value' => '400000', 'received_value' => '400000', 'prior_refund_amount' => '0', 'prior_debt_cancel_amount' => '0'],
    'payment' => ['mode' => 'KNOWN_PAYMENT', 'effective_paid' => '250000', 'effective_credit' => '150000', 'old_debt_collection' => '0'],
    'confirmation' => ['paid_total' => '250000', 'unpaid_total' => '150000', 'confirmed_paid_amount' => '250000', 'confirmed_unpaid_amount' => '150000', 'refund_amount' => '250000', 'debt_cancel_amount' => '150000', 'reason' => 'Hàng được nhận lại theo phiếu nguồn.', 'evidence_note' => 'Đã đối chiếu chứng từ lúc mua và xác nhận của khách.'],
    'account' => ['id' => $id(3), 'site_id' => $id(1), 'customer_id' => $id(2), 'status' => 'READY', 'balance' => '450000', 'version' => 7, 'expected_version' => 7, 'sequence' => '12'],
];
$unpaid = array_replace_recursive($resolution, ['payment' => ['effective_paid' => '0', 'effective_credit' => '400000'], 'confirmation' => ['paid_total' => '0', 'unpaid_total' => '400000', 'confirmed_paid_amount' => '0', 'confirmed_unpaid_amount' => '400000', 'refund_amount' => '0', 'debt_cancel_amount' => '400000']]);
$paid = array_replace_recursive($resolution, ['payment' => ['effective_paid' => '400000', 'effective_credit' => '0'], 'confirmation' => ['paid_total' => '400000', 'unpaid_total' => '0', 'confirmed_paid_amount' => '400000', 'confirmed_unpaid_amount' => '0', 'refund_amount' => '400000', 'debt_cancel_amount' => '0'], 'account' => ['balance' => '300000']]);
$partial = array_replace_recursive($resolution, ['source' => ['value' => '100000', 'unresolved_value' => '100000'], 'sale' => ['received_value' => '100000'], 'confirmation' => ['confirmed_paid_amount' => '60000', 'confirmed_unpaid_amount' => '40000', 'refund_amount' => '60000', 'debt_cancel_amount' => '40000']]);
$legacy = $unpaid;
$legacy['payment'] = ['mode' => 'LEGACY_OPENING', 'opening' => ['id' => $id(90), 'site_id' => $id(1), 'customer_id' => $id(2), 'amount' => '500000', 'status' => 'POSTED'], 'sale_id' => $id(10), 'evidenced_original_unpaid' => '400000', 'prior_opening_cancellations' => '100000', 'evidence_note' => 'Nợ đơn 10 thuộc chứng từ nợ đầu 90; xác nhận và số dư gốc đã đối chiếu.'];
$obligation = ['id' => $id(50), 'site_id' => $id(1), 'sale_id' => $id(10), 'source_id' => $id(101), 'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $id(2), 'approved_amount' => '250000', 'paid_amount' => '0', 'remaining_amount' => '250000', 'reserved_amount' => '0', 'status' => 'APPROVED_PENDING_PAYOUT', 'version' => 1];
$cash = ['id' => $id(60), 'site_id' => $id(1), 'state' => 'OPEN', 'shift_status' => 'OPEN', 'posted_balance' => '500000', 'version' => 5, 'sequence' => '20'];
$pendingIntent = ['id' => $id(70), 'obligation_id' => $id(50), 'cash_session_id' => $id(60), 'site_id' => $id(1), 'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $id(2), 'reserved_amount' => '100000', 'status' => 'PENDING_CONFIRMATION', 'version' => 1, 'payout_id' => null, 'actual_amount' => null, 'not_delivered' => false, 'cancellation_reason' => null, 'remainder_not_delivered' => false, 'remainder_reason' => null];
$create = ['operation' => 'CREATE', 'intent_id' => $id(70), 'amount' => '100000', 'actual_amount' => null, 'method' => 'CASH', 'beneficiary_kind' => 'CUSTOMER', 'beneficiary_key' => $id(2), 'expected_obligation_version' => 1, 'expected_cash_version' => 5, 'expected_intent_version' => null, 'confirmed_not_delivered' => false, 'cancellation_reason' => null, 'remainder_not_delivered' => false, 'remainder_reason' => null];
$confirm = array_replace($create, ['operation' => 'CONFIRM', 'actual_amount' => '100000', 'expected_obligation_version' => 2, 'expected_intent_version' => 1]);
$cancel = array_replace($confirm, ['operation' => 'CANCEL', 'actual_amount' => null, 'confirmed_not_delivered' => true, 'cancellation_reason' => 'Đã đối chiếu và xác nhận chưa giao tiền.']);
$empty = ['obligation' => $obligation, 'cash' => $cash, 'intents' => []];
$pending = array_replace_recursive($empty, ['obligation' => ['reserved_amount' => '100000', 'version' => 2], 'intents' => [$pendingIntent]]);
$postedIntent = array_replace($pendingIntent, ['status' => 'POSTED', 'version' => 2, 'payout_id' => $id(80), 'actual_amount' => '100000']);
$posted = array_replace_recursive($empty, ['obligation' => ['paid_amount' => '100000', 'remaining_amount' => '150000', 'status' => 'PARTIALLY_PAID', 'version' => 3], 'cash' => ['posted_balance' => '400000', 'version' => 6, 'sequence' => '21'], 'intents' => [$postedIntent]]);
$lastIntent = array_replace($pendingIntent, ['id' => $id(71), 'reserved_amount' => '150000']);
$last = array_replace_recursive($posted, ['obligation' => ['reserved_amount' => '150000', 'version' => 4], 'intents' => [$postedIntent, $lastIntent]]);

return ['id' => $id, 'resolutions' => compact('resolution', 'unpaid', 'paid', 'partial', 'legacy'), 'payouts' => compact('empty', 'pending', 'posted', 'last'), 'commands' => compact('create', 'confirm', 'cancel'), 'intents' => compact('pendingIntent', 'postedIntent', 'lastIntent')];
