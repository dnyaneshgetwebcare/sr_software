<?php

namespace backend\models;

use yii\base\Model;

/**
 * PaymentReportSearch
 *
 * Read-only search helpers powering the React report SPA at ?r=report/index.
 * Ports the SQL from PaymentMasterSearch (searchTransaction / searchSummary /
 * searchOverview) but returns plain arrays + totals so React can consume JSON.
 *
 * No existing files (PaymentReportController, PaymentMasterSearch) are touched.
 */
class PaymentReportSearch extends Model
{
    public $from_date;
    public $to_date;
    public $mode_of_payment;
    public $type;
    public $received_by;
    public $sendto;
    public $received_during;
    public $customer_id;
    public $customer_name;
    public $booking_id;
    public $date;
    public $page = 1;
    public $page_size = 50;
    public $sort;
    public $all = 0;

    public function rules()
    {
        return [
            [
                [
                    'from_date', 'to_date', 'mode_of_payment', 'type', 'received_by',
                    'sendto', 'received_during', 'customer_id', 'customer_name',
                    'booking_id', 'date', 'page', 'page_size', 'sort', 'all',
                ],
                'safe',
            ],
        ];
    }

    /**
     * Detail View — flat transaction list (one row per payment).
     *
     * @return array{rows: array[], total: int, page: int, page_size: int, page_summary: array}
     */
    public function searchDetail(array $params)
    {
        $this->load($params, '');

        $select = [
            'payment_master.payment_id',
            'payment_master.date',
            'booking_header.booking_id',
            'customer_master.name AS customer_name',
            'payment_master.type',
            'payment_master.mode_of_payment',
            'payment_master.received_by',
            'payment_master.sendto',
            'payment_master.received_during',
            'payment_master.amount',
            'booking_header.pickup_date',
            'booking_header.return_date',
            'booking_header.booking_date',
            'booking_header.rent_amount',
            'booking_header.discount',
            'booking_header.extra_amount',
            'booking_header.issues_penalty',
            'booking_header.deposite_amount',
            'booking_header.return_amount',
            'booking_header.cancellation_charges',
            'booking_header.order_status',
            'booking_header.other_charges',
        ];

        $query = PaymentMaster::find()
            ->select($select)
            ->leftJoin('booking_header', 'booking_header.booking_id = payment_master.booking_id')
            ->leftJoin('customer_master', 'booking_header.customer_id = customer_master.id');

        $this->applyCommonFilters($query, 'payment_master.date');

        // Apply per-column filters
        if ($this->date !== null && $this->date !== '') {
            $query->andWhere(['payment_master.date' => $this->normalizeDate($this->date)]);
        }
        if ($this->booking_id !== null && $this->booking_id !== '') {
            $query->andWhere(['payment_master.booking_id' => $this->booking_id]);
        }

        // Multi-select arrays for type / mode_of_payment, or single value
        $this->applyInOrLike($query, 'payment_master.type', $this->type);
        $this->applyInOrLike($query, 'payment_master.mode_of_payment', $this->mode_of_payment);
        $this->applyInOrLike($query, 'payment_master.received_by', $this->received_by);
        $this->applyInOrLike($query, 'payment_master.received_during', $this->received_during);
        $this->applyInOrLike($query, 'payment_master.sendto', $this->sendto);

        if ($this->customer_id !== null && $this->customer_id !== '') {
            $query->andWhere(['booking_header.customer_id' => $this->customer_id]);
        }
        if ($this->customer_name !== null && $this->customer_name !== '') {
            $query->andWhere(['like', 'customer_master.name', $this->customer_name]);
        }

        $this->applySort($query, [
            'date' => 'payment_master.date',
            'booking_id' => 'booking_header.booking_id',
            'customer_name' => 'customer_master.name',
            'booking_date' => 'booking_header.booking_date',
            'pickup_date' => 'booking_header.pickup_date',
            'return_date' => 'booking_header.return_date',
            'order_status' => 'booking_header.order_status',
            'type' => 'payment_master.type',
            'mode_of_payment' => 'payment_master.mode_of_payment',
            'received_by' => 'payment_master.received_by',
            'sendto' => 'payment_master.sendto',
            'received_during' => 'payment_master.received_during',
            'amount' => 'payment_master.amount',
        ], [
            ['payment_master.date', SORT_ASC],
            ['booking_header.booking_id', SORT_ASC],
            ['payment_master.payment_id', SORT_ASC],
        ]);

        // Page summary uses the unpaginated total via a sum query
        $sumQuery = clone $query;
        $sumQuery->select([
            "SUM(CASE WHEN payment_master.type NOT IN ('Return-Payment','Return-Deposit','Other-Charges','Cancel-Charge') THEN payment_master.amount ELSE 0 END) AS paid_total",
            "SUM(CASE WHEN payment_master.type IN ('Return-Payment','Return-Deposit') THEN payment_master.amount ELSE 0 END) AS return_total",
        ]);
        $sumQuery->orderBy([]);
        $summaryRow = $sumQuery->createCommand()->queryOne();

        $countQuery = (clone $query)->select(['payment_master.payment_id'])->orderBy([]);
        $total = (int) $countQuery->count('DISTINCT payment_master.payment_id');

        $rows = $this->paginate($query)->createCommand()->queryAll();
        $rows = $this->normalizeRows($rows, [
            'date', 'pickup_date', 'return_date', 'booking_date',
        ]);

        // Derive Paid / Return columns for table convenience
        foreach ($rows as &$row) {
            $type = isset($row['type']) ? $row['type'] : '';
            $amt = isset($row['amount']) ? (float) $row['amount'] : 0;
            $isReturn = in_array($type, ['Return-Payment', 'Return-Deposit'], true);
            $isNoFlow = in_array($type, ['Other-Charges', 'Cancel-Charge'], true);
            $row['paid'] = (!$isReturn && !$isNoFlow) ? $amt : 0;
            $row['return'] = $isReturn ? $amt : 0;
        }
        unset($row);

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => (int) $this->page,
            'page_size' => $this->effectivePageSize(),
            'page_summary' => [
                'paid_total' => (float) ($summaryRow['paid_total'] ?? 0),
                'return_total' => (float) ($summaryRow['return_total'] ?? 0),
            ],
        ];
    }

    /**
     * Daily Summary — one row per date with cash/online breakdown.
     */
    public function searchDailySummary(array $params)
    {
        $this->load($params, '');

        $select = [
            'payment_master.date',
            "SUM(CASE WHEN payment_master.mode_of_payment = 'Cash' AND payment_master.type IN ('Advance','Per-payment','Deposit','Final-Payment','Cancel-Charge') THEN payment_master.amount ELSE 0 END) AS cash_recv",
            "SUM(CASE WHEN payment_master.mode_of_payment = 'Cash' AND payment_master.type IN ('Return-Deposit','Return-Payment') THEN payment_master.amount ELSE 0 END) AS cash_return",
            "SUM(CASE WHEN payment_master.mode_of_payment NOT IN ('Cash','Deposit','Credit','Carry_Frwd') AND payment_master.type IN ('Advance','Per-payment','Deposit','Final-Payment','Cancel-Charge') THEN payment_master.amount ELSE 0 END) AS online_recv_total",
            "SUM(CASE WHEN payment_master.mode_of_payment NOT IN ('Cash','Deposit','Credit','Carry_Frwd') AND payment_master.type IN ('Advance','Per-payment','Deposit','Final-Payment','Cancel-Charge') AND payment_master.sendto = 'Company' THEN payment_master.amount ELSE 0 END) AS online_recv_company",
            "SUM(CASE WHEN payment_master.mode_of_payment NOT IN ('Cash','Deposit','Credit','Carry_Frwd') AND payment_master.type IN ('Advance','Per-payment','Deposit','Final-Payment','Cancel-Charge') AND (payment_master.sendto IS NULL OR payment_master.sendto <> 'Company') THEN payment_master.amount ELSE 0 END) AS online_recv_other",
            "SUM(CASE WHEN payment_master.mode_of_payment NOT IN ('Cash','Deposit','Credit','Carry_Frwd') AND payment_master.type IN ('Return-Deposit','Return-Payment') THEN payment_master.amount ELSE 0 END) AS online_return",
            "SUM(CASE WHEN payment_master.type IN ('Other-Charges') THEN payment_master.amount ELSE 0 END) AS extra",
        ];

        $query = PaymentMaster::find()
            ->select($select)
            ->groupBy(['payment_master.date']);

        $this->applyCommonFilters($query, 'payment_master.date');
        $this->applyInOrLike($query, 'payment_master.mode_of_payment', $this->mode_of_payment);

        $query->orderBy(['payment_master.date' => SORT_ASC]);
        $rows = $query->createCommand()->queryAll();

        // Derive Balance Cash = cash_recv - cash_return
        $grand = [
            'cash_recv' => 0,
            'cash_return' => 0,
            'online_recv_total' => 0,
            'online_recv_company' => 0,
            'online_recv_other' => 0,
            'online_return' => 0,
            'extra' => 0,
            'balance_cash' => 0,
        ];
        foreach ($rows as &$row) {
            $row['cash_recv'] = (float) $row['cash_recv'];
            $row['cash_return'] = (float) $row['cash_return'];
            $row['online_recv_total'] = (float) $row['online_recv_total'];
            $row['online_recv_company'] = (float) $row['online_recv_company'];
            $row['online_recv_other'] = (float) $row['online_recv_other'];
            $row['online_return'] = (float) $row['online_return'];
            $row['extra'] = (float) $row['extra'];
            $row['balance_cash'] = $row['cash_recv'] - $row['cash_return'];

            foreach (array_keys($grand) as $k) {
                $grand[$k] += $row[$k];
            }
        }
        unset($row);

        return [
            'rows' => $rows,
            'total' => count($rows),
            'grand_total' => $grand,
        ];
    }

    /**
     * Detail Overview — one row per booking with received/returned aggregates.
     */
    public function searchDetailOverview(array $params)
    {
        $this->load($params, '');

        $paymentAgg = "(SELECT
            booking_id,
            SUM(CASE WHEN mode_of_payment = 'Cash' AND type NOT IN ('Return-Payment','Return-Deposit') THEN amount ELSE 0 END) AS cash_recv,
            SUM(CASE WHEN mode_of_payment = 'Cash' AND type IN ('Return-Payment','Return-Deposit') THEN amount ELSE 0 END) AS cash_return,
            SUM(CASE WHEN mode_of_payment IN ('Google Pay','Phone Pe','Bank Transfer','Paytm','Other') AND type NOT IN ('Return-Payment','Return-Deposit') THEN amount ELSE 0 END) AS online_recv,
            SUM(CASE WHEN mode_of_payment IN ('Google Pay','Phone Pe','Bank Transfer','Paytm','Other') AND type IN ('Return-Payment','Return-Deposit') THEN amount ELSE 0 END) AS online_return
            FROM payment_master
            GROUP BY booking_id)";

        $select = [
            'booking_header.booking_id',
            'customer_master.name AS customer_name',
            'booking_header.pickup_date',
            'booking_header.return_date',
            'booking_header.booking_date',
            'booking_header.order_status',
            'booking_header.rent_amount',
            'booking_header.discount',
            'booking_header.extra_amount',
            'booking_header.issues_penalty',
            'booking_header.deposite_amount',
            'booking_header.return_amount',
            'booking_header.cancellation_charges',
            'booking_header.other_charges',
            'COALESCE(payment_agg.cash_recv,0) AS cash_recv',
            'COALESCE(payment_agg.cash_return,0) AS cash_return',
            'COALESCE(payment_agg.online_recv,0) AS online_recv',
            'COALESCE(payment_agg.online_return,0) AS online_return',
            '(COALESCE(booking_header.rent_amount,0) - COALESCE(booking_header.discount,0)'
              . ' + COALESCE(booking_header.cancellation_charges,0)'
              . ' + COALESCE(booking_header.other_charges,0)'
              . ' + COALESCE(booking_header.extra_amount,0)'
              . ' - COALESCE(booking_header.issues_penalty,0)) AS total_earning',
        ];

        $query = BookingHeader::find()
            ->select($select)
            ->leftJoin($paymentAgg . ' AS payment_agg', 'booking_header.booking_id = payment_agg.booking_id')
            ->leftJoin('customer_master', 'booking_header.customer_id = customer_master.id');

        $this->applyCommonFilters($query, 'booking_header.pickup_date');

        if ($this->booking_id !== null && $this->booking_id !== '') {
            $query->andWhere(['booking_header.booking_id' => $this->booking_id]);
        }
        if ($this->customer_id !== null && $this->customer_id !== '') {
            $query->andWhere(['booking_header.customer_id' => $this->customer_id]);
        }
        if ($this->customer_name !== null && $this->customer_name !== '') {
            $query->andWhere(['like', 'customer_master.name', $this->customer_name]);
        }

        $this->applySort($query, [
            'booking_id' => 'booking_header.booking_id',
            'customer_name' => 'customer_master.name',
            'booking_date' => 'booking_header.booking_date',
            'pickup_date' => 'booking_header.pickup_date',
            'return_date' => 'booking_header.return_date',
            'order_status' => 'booking_header.order_status',
            'rent_amount' => 'booking_header.rent_amount',
            'deposite_amount' => 'booking_header.deposite_amount',
        ], [
            ['booking_header.pickup_date', SORT_ASC],
            ['booking_header.booking_id', SORT_ASC],
        ]);

        $countQuery = (clone $query)->select(['booking_header.booking_id'])->orderBy([]);
        $total = (int) $countQuery->count('DISTINCT booking_header.booking_id');

        $rows = $this->paginate($query)->createCommand()->queryAll();
        $rows = $this->normalizeRows($rows, ['pickup_date', 'return_date', 'booking_date']);

        $grand = [
            'rent_amount' => 0, 'discount' => 0, 'extra_amount' => 0,
            'issues_penalty' => 0, 'deposite_amount' => 0, 'return_amount' => 0,
            'cancellation_charges' => 0, 'other_charges' => 0,
            'cash_recv' => 0, 'cash_return' => 0,
            'online_recv' => 0, 'online_return' => 0, 'total_earning' => 0,
        ];

        foreach ($rows as $row) {
            foreach (array_keys($grand) as $k) {
                if (isset($row[$k])) {
                    $grand[$k] += (float) $row[$k];
                }
            }
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => (int) $this->page,
            'page_size' => $this->effectivePageSize(),
            'grand_total' => $grand,
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function applyCommonFilters($query, $dateColumn)
    {
        if ($this->from_date !== null && $this->from_date !== ''
            && $this->to_date !== null && $this->to_date !== ''
        ) {
            $from = $this->normalizeDate($this->from_date);
            $to = $this->normalizeDate($this->to_date);
            if ($from !== null) {
                $query->andWhere(['>=', $dateColumn, $from]);
            }
            if ($to !== null) {
                $query->andWhere(['<=', $dateColumn, $to]);
            }
        }
    }

    /**
     * Applies an IN filter when given an array, falls back to LIKE for a
     * single string value. Empty values are ignored.
     */
    private function applyInOrLike($query, $column, $value)
    {
        if ($value === null || $value === '' || $value === []) {
            return;
        }
        if (is_array($value)) {
            $value = array_values(array_filter($value, function ($v) {
                return $v !== '' && $v !== null;
            }));
            if (empty($value)) {
                return;
            }
            $query->andWhere(['IN', $column, $value]);
        } else {
            $query->andWhere(['=', $column, $value]);
        }
    }

    private function applySort($query, array $map, array $default)
    {
        $sort = is_string($this->sort) ? trim($this->sort) : '';
        if ($sort === '') {
            $query->orderBy($default);
            return;
        }
        $dir = SORT_ASC;
        if ($sort[0] === '-') {
            $dir = SORT_DESC;
            $sort = substr($sort, 1);
        }
        if (isset($map[$sort])) {
            $query->orderBy([$map[$sort] => $dir]);
        } else {
            $query->orderBy($default);
        }
    }

    private function paginate($query)
    {
        if ($this->isAll()) {
            return $query;
        }
        $page = max(1, (int) $this->page);
        $size = $this->effectivePageSize();
        $query->offset(($page - 1) * $size)->limit($size);
        return $query;
    }

    private function effectivePageSize()
    {
        $size = (int) $this->page_size;
        if ($size <= 0) {
            $size = 50;
        }
        return min($size, 500);
    }

    private function isAll()
    {
        return in_array($this->all, [1, '1', true, 'true'], true);
    }

    /**
     * Converts dd-mm-yyyy / dd/mm/yyyy / yyyy-mm-dd input to Y-m-d, returns
     * null if unparseable.
     */
    private function normalizeDate($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }
        if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $value, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        return date('Y-m-d', $ts);
    }

    /**
     * Casts numeric fields to floats and normalizes dates to ISO so the
     * JSON payload is friendly to the React side.
     */
    private function normalizeRows(array $rows, array $dateColumns = [])
    {
        $numericKeys = [
            'amount', 'rent_amount', 'discount', 'extra_amount', 'issues_penalty',
            'deposite_amount', 'return_amount', 'cancellation_charges', 'other_charges',
            'paid', 'return',
            'cash_recv', 'cash_return', 'online_recv', 'online_return',
            'online_recv_company', 'online_recv_other', 'online_recv_total',
            'extra', 'balance_cash', 'total_earning',
        ];

        foreach ($rows as &$row) {
            foreach ($numericKeys as $key) {
                if (array_key_exists($key, $row) && $row[$key] !== null) {
                    $row[$key] = (float) $row[$key];
                }
            }
            foreach ($dateColumns as $key) {
                if (isset($row[$key]) && $row[$key] !== null && $row[$key] !== '') {
                    $ts = strtotime($row[$key]);
                    if ($ts !== false) {
                        $row[$key] = date('Y-m-d', $ts);
                    }
                }
            }
        }
        unset($row);

        return $rows;
    }
}
