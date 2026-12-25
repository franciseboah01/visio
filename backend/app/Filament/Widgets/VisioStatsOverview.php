<?php

namespace App\Filament\Widgets;

use App\Enums\ChannelHealthStatus;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Channel;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserDevice;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class VisioStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $clientsCount = User::where('role', UserRole::Client)->count();
        $activeSubs = Subscription::where('status', SubscriptionStatus::Active)->count();
        $trialSubs = Subscription::where('status', SubscriptionStatus::Trial)->count();
        $graceSubs = Subscription::where('status', SubscriptionStatus::GracePeriod)->count();
        $activeDevices = UserDevice::active()->count();
        $monthlyRevenue = (int) Payment::where('status', PaymentStatus::Paid)
            ->where('paid_at', '>=', now()->startOfMonth())
            ->sum('amount_fcfa');
        $activeChannels = Channel::active()->count();
        $totalChannels = Channel::count();
        $onlineChannels = Channel::active()->where('health_status', ChannelHealthStatus::Online)->count();

        return [
            Stat::make('Clients inscrits', (string) $clientsCount)
                ->description("{$activeDevices} appareil(s) connecté(s)")
                ->color('primary'),
            Stat::make('Abonnés actifs', (string) $activeSubs)
                ->description("{$trialSubs} en essai · {$graceSubs} en prolongation")
                ->color('success'),
            Stat::make('Chaînes actives', "{$activeChannels} / {$totalChannels}")
                ->description("{$onlineChannels} vérifiée(s) en ligne")
                ->color('info'),
            Stat::make('Revenus du mois', number_format($monthlyRevenue, 0, ',', ' ').' FCFA')
                ->description('Paiements validés ce mois')
                ->color('warning'),
        ];
    }
}
