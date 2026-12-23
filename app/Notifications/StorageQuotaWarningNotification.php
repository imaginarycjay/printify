<?php

namespace App\Notifications;

use App\Models\PrintShop;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StorageQuotaWarningNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $printShopId;

    public string $shopName;

    public function __construct(
        PrintShop $shop,
        public float $usagePercent,
        public string $usedLabel,
        public string $quotaLabel,
    ) {
        $this->printShopId = $shop->id;
        $this->shopName = $shop->name;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payload = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject((string) $payload['title'])
            ->line((string) $payload['message'])
            ->action('Review Storage & Retention', (string) $payload['action_url']);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $pct = number_format($this->usagePercent, 1);

        return [
            'title' => "Storage Quota Alert: {$this->shopName} ({$pct}%)",
            'message' => "Private file storage is at {$this->usedLabel} of {$this->quotaLabel} ({$pct}%). Complete pending pickups or shorten your retention window so expired artwork is purged automatically.",
            'print_shop_id' => $this->printShopId,
            'usage_percent' => $this->usagePercent,
            'action_url' => route('owner.platform').'#storage-health',
        ];
    }
}
