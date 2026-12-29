<?php

namespace App\Http\Livewire\Admins;

use App\Models\ProductInvoice;
use Livewire\Component;
use Livewire\WithPagination;

/** Reports → Product Invoices: product sales, separate from patient revenue. */
class ProductInvoiceReport extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public const PAYMENT_MODE_OPTIONS = ['Cash', 'Card', 'Bank Transfer', 'Other'];

    public $filter_from = '';
    public $filter_to = '';
    public $filter_status = '';
    public $filter_payment_mode = '';

    public function resetFilters()
    {
        $this->filter_from = '';
        $this->filter_to = '';
        $this->filter_status = '';
        $this->filter_payment_mode = '';
        $this->resetPage();
    }

    public static function filtered(array $filters)
    {
        $paymentMode = $filters['payment_mode'] ?? null;

        $rows = ProductInvoice::with(['items', 'payments', 'invoice.patient', 'patient'])
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->when($paymentMode, fn ($q) => $q->whereHas('payments', fn ($q2) => $q2->where('payment_mode', $paymentMode)))
            ->latest()
            ->latest('id')
            ->get();

        return match ($filters['status'] ?? '') {
            'paid' => $rows->filter(fn ($pi) => $pi->unpaid_total <= 0)->values(),
            'unpaid' => $rows->filter(fn ($pi) => $pi->unpaid_total > 0)->values(),
            default => $rows,
        };
    }

    public static function paidForMode(ProductInvoice $pi, ?string $paymentMode = null): float
    {
        if (!$paymentMode) {
            return $pi->paid_total;
        }

        return round((float) $pi->payments->where('payment_mode', $paymentMode)->sum('amount'), 2);
    }

    public function exportCsv()
    {
        $filters = $this->filters();
        $rows = self::filtered($filters);
        $paymentMode = $filters['payment_mode'] ?? null;

        return response()->streamDownload(function () use ($rows, $paymentMode) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['PI no', 'Date', 'Patient / buyer', 'Patient invoice', 'Type', 'Payment Mode', 'Total', 'Paid', 'Unpaid']);
            foreach ($rows as $pi) {
                $modes = $pi->payments->pluck('payment_mode')->filter()->unique()->implode(', ') ?: '-';
                $paid = self::paidForMode($pi, $paymentMode);
                fputcsv($out, [
                    $pi->pi_no, $pi->created_at->toDateString(), $pi->buyer_name, $pi->invoice->invoice_number ?? '',
                    $pi->source === 'recipe' ? 'Consumables for services' : 'Products',
                    $modes,
                    number_format($pi->grand_total, 2, '.', ''), number_format($paid, 2, '.', ''), number_format($pi->unpaid_total, 2, '.', ''),
                ]);
            }
            fclose($out);
        }, 'product-invoices-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    protected function filters(): array
    {
        return [
            'from' => $this->filter_from ?: null,
            'to' => $this->filter_to ?: null,
            'status' => $this->filter_status,
            'payment_mode' => $this->filter_payment_mode ?: null,
        ];
    }

    public function render()
    {
        $filters = $this->filters();
        $paymentMode = $filters['payment_mode'];
        $rows = self::filtered($filters);
        $rows->each(fn ($pi) => $pi->paid_for_mode = self::paidForMode($pi, $paymentMode));
        $perPage = 15;
        $page = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();

        return view('livewire.admins.product-invoice-report', [
            'productInvoices' => new \Illuminate\Pagination\LengthAwarePaginator($rows->slice(($page - 1) * $perPage, $perPage)->values(), $rows->count(), $perPage, $page, ['path' => request()->url()]),
            'summary' => [
                'count' => $rows->count(),
                'total' => $rows->sum(fn ($pi) => $pi->grand_total),
                'paid' => $rows->sum(fn ($pi) => $pi->paid_for_mode),
                'unpaid' => $rows->sum(fn ($pi) => $pi->unpaid_total),
            ],
            'filters' => array_filter($filters),
        ])->layout('admins.layouts.app');
    }
}
