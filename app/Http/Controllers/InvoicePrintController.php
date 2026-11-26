<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Settings;
use Illuminate\View\View;

class InvoicePrintController extends Controller
{
    public function __invoke(Invoice $invoice): View
    {
        return view('admins.invoices.print', [
            'invoice' => $invoice->load(['items', 'payments', 'patient', 'doctor.employ']),
            'settings' => Settings::pluck('value', 'key')->toArray(),
        ]);
    }
}
