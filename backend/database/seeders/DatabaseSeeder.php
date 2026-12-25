<?php

namespace Database\Seeders;

use App\Enums\PlanCode;
use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\M3uSource;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Compte Administrateur par défaut (surchargeable via .env en production)
        User::updateOrCreate(
            ['email' => (string) env('VISIO_ADMIN_EMAIL', 'admin@visio.local')],
            [
                'name' => (string) env('VISIO_ADMIN_NAME', 'Admin Visio'),
                'phone' => (string) env('VISIO_ADMIN_PHONE', '+2250000000000'),
                'password' => Hash::make((string) env('VISIO_ADMIN_PASSWORD', 'password')),
                'role' => UserRole::Admin,
                'is_active' => true,
            ]
        );

        // 2. Formule unique déclinée en 4 durées (tarifs par défaut en FCFA, modifiables dans Filament)
        $plans = [
            [
                'code' => PlanCode::Monthly,
                'name' => 'Mensuel',
                'duration_days' => 30,
                'price_fcfa' => 2500,
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'code' => PlanCode::Quarterly,
                'name' => 'Trimestriel',
                'duration_days' => 90,
                'price_fcfa' => 6500,
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'code' => PlanCode::Semiannual,
                'name' => 'Semestriel',
                'duration_days' => 180,
                'price_fcfa' => 12000,
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'code' => PlanCode::Annual,
                'name' => 'Annuel',
                'duration_days' => 365,
                'price_fcfa' => 22000,
                'is_active' => true,
                'sort_order' => 4,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(
                ['code' => $plan['code']->value],
                $plan
            );
        }

        // 3. Paramètres globaux par défaut
        $settings = [
            [
                'key' => 'trial_days',
                'value' => 3,
                'type' => 'integer',
                'description' => "Durée de la période d'essai gratuite à l'inscription (en jours).",
            ],
            [
                'key' => 'grace_days',
                'value' => 2,
                'type' => 'integer',
                'description' => "Durée de la période de prolongation (grâce) après expiration d'un abonnement (en jours).",
            ],
            [
                'key' => 'max_devices_per_user',
                'value' => 2,
                'type' => 'integer',
                'description' => "Nombre maximal d'appareils connectés simultanément par compte.",
            ],
            [
                'key' => 'currency',
                'value' => 'XOF',
                'type' => 'string',
                'description' => 'Code devise (XOF / FCFA).',
            ],
            [
                'key' => 'payment_instructions',
                'value' => "Pour activer ou renouveler votre abonnement Visio, effectuez votre paiement Mobile Money puis contactez le support avec votre numéro de téléphone d'inscription.",
                'type' => 'string',
                'description' => "Instructions de paiement affichées aux clients avant l'intégration Mobile Money automatique.",
            ],
            [
                'key' => 'catalog_version',
                'value' => 1,
                'type' => 'integer',
                'description' => 'Version du catalogue TV (incrémentée à chaque modification).',
            ],
            [
                'key' => 'announcement_enabled',
                'value' => true,
                'type' => 'boolean',
                'description' => "Active ou masque la bannière d'annonces sur l'accueil.",
            ],
            [
                'key' => 'announcement_title',
                'value' => 'Bienvenue sur Visio TV',
                'type' => 'string',
                'description' => "Titre de la bannière d'annonces.",
            ],
            [
                'key' => 'announcement_message',
                'value' => 'Profitez de toutes vos chaînes en direct sur téléphone, Android TV et PC.',
                'type' => 'string',
                'description' => "Texte de la bannière d'annonces.",
            ],
        ];

        foreach ($settings as $setting) {
            AppSetting::setValue(
                $setting['key'],
                $setting['value'],
                $setting['type'],
                $setting['description']
            );
        }

        // 4. Source M3U GitHub unique par défaut (surchargeable via .env et modifiable dans Filament)
        M3uSource::firstOrCreate(
            ['url' => (string) env('VISIO_M3U_URL', 'https://iptv-org.github.io/iptv/index.m3u')],
            [
                'name' => 'IPTV-Org Principal (GitHub)',
                'epg_url' => env('VISIO_EPG_URL') ?: null,
                'exclude_geo_blocked' => true,
                'exclude_not_247' => false,
                'sync_interval_hours' => 12,
                'is_active' => true,
            ]
        );
    }
}
