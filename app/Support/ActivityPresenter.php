<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Enums\JobPostStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Enums\SlotStatus;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

/**
 * Présentation lisible (français) des entrées du journal : types, actions et changements « ancien → nouveau ».
 */
class ActivityPresenter
{
    /** @var array<string, string> */
    public const LOGS = [
        'workflow' => 'Candidature (workflow)',
        'application' => 'Candidature',
        'interview' => 'Entretien',
        'interview_slot' => 'Créneau',
        'opinion' => 'Avis',
        'job_post' => 'Offre',
        'sector' => 'Secteur',
        'user' => 'Utilisateur',
    ];

    /** @var array<string, string> */
    public const EVENTS = [
        'created' => 'Création',
        'updated' => 'Modification',
        'deleted' => 'Suppression',
        'restored' => 'Restauration',
        'submitted' => 'Candidature envoyée',
        'withdrawn' => 'Retrait',
        'first_opinion' => 'Premier avis',
        'accepted' => 'Acceptation',
        'rejected' => 'Refus',
        'interview_proposed' => 'Entretien proposé',
        'slot_accepted' => 'Créneau accepté',
        'counter_proposed' => 'Contre-proposition',
        'counter_accepted' => 'Contre-proposition acceptée',
        'counter_refused' => 'Contre-proposition refusée',
        'report_finalized' => 'Compte-rendu finalisé',
        'interview_opinion' => "Avis d'entretien",
        'hr_opinion' => 'Avis DRH',
        'hired' => 'Recrutement',
        'not_retained' => 'Non retenu',
        'closed' => 'Fermeture',
        'roles_changed' => 'Rôles modifiés',
    ];

    /** @var array<string, string> */
    private const FIELDS = [
        'name' => 'Nom',
        'email' => 'E-mail',
        'sector_id' => 'Secteur',
        'manager_id' => 'Responsable',
        'description' => 'Description',
        'title' => 'Intitulé',
        'location' => 'Lieu',
        'contract_type' => 'Contrat',
        'positions_count' => 'Places',
        'status' => 'Statut',
        'opens_at' => 'Ouverture',
        'closes_at' => 'Clôture',
        'rejection_reason' => 'Motif du refus',
        'decided_by' => 'Décidé par',
        'validated_by' => 'Validé par',
        'location_or_link' => 'Lieu / lien',
        'report_finalized_at' => 'Compte-rendu finalisé le',
        'confirmed_slot_id' => 'Créneau confirmé',
        'starts_at' => 'Date',
        'duration_minutes' => 'Durée (min)',
        'refusal_reason' => 'Motif du refus',
        'type' => 'Type',
        'value' => 'Avis',
        'comment' => 'Commentaire',
        'roles' => 'Rôles',
        'old_status' => 'Ancien statut',
        'new_status' => 'Nouveau statut',
    ];

    public static function logLabel(?string $log): string
    {
        return self::LOGS[$log] ?? (string) $log;
    }

    public static function eventLabel(?string $event): string
    {
        return self::EVENTS[$event] ?? (string) $event;
    }

    /**
     * @return list<array{field: string, old: string, new: string}>
     */
    public static function changes(Activity $activity): array
    {
        $new = (array) $activity->properties->get('attributes', []);
        $old = (array) $activity->properties->get('old', []);

        if ($new === [] && $activity->properties->has('new_status')) {
            $new = ['status' => $activity->properties->get('new_status')];
            $old = $activity->properties->has('old_status') ? ['status' => $activity->properties->get('old_status')] : [];
        }

        if ($new === [] && $activity->properties->has('roles')) {
            $new = ['roles' => $activity->properties->get('roles')];
            $old = $activity->properties->has('old_roles') ? ['roles' => $activity->properties->get('old_roles')] : [];
        }

        return collect($new)
            ->map(fn ($value, string $field) => [
                'field' => self::FIELDS[$field] ?? $field,
                'old' => array_key_exists($field, $old) ? self::format($field, $old[$field], $activity) : '—',
                'new' => self::format($field, $value, $activity),
            ])
            ->values()
            ->all();
    }

    private static function format(string $field, mixed $value, Activity $activity): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (is_array($value)) {
            return implode(', ', $value);
        }

        return match ($field) {
            'status', 'old_status', 'new_status' => match ($activity->log_name) {
                'job_post' => JobPostStatus::tryFrom($value)?->getLabel(),
                'interview_slot' => SlotStatus::tryFrom($value)?->getLabel(),
                default => ApplicationStatus::tryFrom($value)?->getLabel(),
            } ?? (string) $value,
            'type' => OpinionType::tryFrom($value)?->getLabel() ?? (string) $value,
            'value' => OpinionValue::tryFrom($value)?->getLabel() ?? (string) $value,
            'sector_id' => Sector::find($value)?->name ?? '#'.$value,
            'manager_id', 'decided_by', 'validated_by' => User::find($value)?->name ?? '#'.$value,
            'opens_at', 'closes_at', 'starts_at', 'report_finalized_at' => Carbon::parse($value)->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'description', 'comment' => mb_strimwidth(strip_tags((string) $value), 0, 80, '…'),
            default => (string) $value,
        };
    }

    /** Description française pour les événements Eloquent journalisés automatiquement. */
    public static function modelDescription(string $subject, string $event): string
    {
        return match ($event) {
            'created' => $subject.' créé(e)',
            'updated' => $subject.' modifié(e)',
            'deleted' => $subject.' supprimé(e)',
            'restored' => $subject.' restauré(e)',
            default => $subject.' — '.$event,
        };
    }
}
