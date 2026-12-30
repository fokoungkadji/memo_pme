<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Services\SubscriptionService;
use App\Support\Money;
use Illuminate\Mail\Attachment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Email de facture : un texte court et le PDF en pièce jointe. Envoyé tout de suite (le job
 * de facture est déjà en file) à l'adresse actuelle du compte. Le texte ne contient que la
 * désignation de l'offre (de la configuration) et le total : aucune saisie de l'utilisateur.
 */
class InvoiceIssuedNotification extends Notification
{
    public function __construct(public readonly Invoice $invoice) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->invoice->invoiceData();
        $app = config('app.name');
        $isRenewal = str_ends_with($data->designation, SubscriptionService::RENEWAL_SUFFIX);

        $pdf = Attachment::fromStorageDisk((string) config('billing.invoices.disk'), (string) $this->invoice->pdf_path)
            ->as('Facture-'.$data->number.'.pdf')
            ->withMime('application/pdf');

        return (new MailMessage)
            ->subject(__('mail.invoice.subject', ['number' => $data->number, 'app' => $app]))
            ->greeting(__('mail.greeting'))
            ->line(__($isRenewal ? 'mail.invoice.renewal_intro' : 'mail.invoice.intro', [
                'label' => Str::chopEnd($data->designation, SubscriptionService::RENEWAL_SUFFIX),
                'total' => Money::format($data->amounts->totalCents, $data->currency),
            ]))
            ->line(__('mail.invoice.attached', ['number' => $data->number]))
            ->line(__('mail.invoice.demo'))
            ->action(__('mail.invoice.action'), route('credits.index'))
            ->salutation(__('mail.salutation', ['app' => $app]))
            ->attach($pdf);
    }
}
