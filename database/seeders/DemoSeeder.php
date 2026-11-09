<?php

namespace Database\Seeders;

use App\Enums\ApplicationStatus;
use App\Enums\JobPostStatus;
use App\Enums\OpinionValue;
use App\Enums\Role;
use App\Models\JobPost;
use App\Models\Sector;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Données de démonstration (secteurs tech, offres, ~30 candidatures sur tous les statuts).
 * Les candidatures sont déroulées via ApplicationWorkflow en « voyageant dans le temps » :
 * historique, créneaux, avis et délais sont donc cohérents avec les règles métier.
 */
class DemoSeeder extends Seeder
{
    private ApplicationWorkflow $workflow;

    /** @var array<string, User> */
    private array $staff = [];

    /** @var array<string, Sector> */
    private array $sectors = [];

    public function run(): void
    {
        // Aucune notification réelle : envoi synchrone et HTTP simulé (sinon les jobs partiraient vers Discord plus tard).
        config(['queue.default' => 'sync']);
        Http::fake();
        fake()->seed(2026);
        mt_srand(2026);

        $this->workflow = app(ApplicationWorkflow::class);
        $realNow = CarbonImmutable::now();

        $this->createStaffAndSectors();
        $jobs = $this->createJobPosts($realNow);
        $candidates = $this->createCandidates(30);

        $plan = [
            // [offre, statut cible, il y a N jours, allers-retours de négociation]
            ['backend', ApplicationStatus::Hired, 40, 1],
            ['backend', ApplicationStatus::Hired, 12, 0],
            ['data', ApplicationStatus::Hired, 38, 2],
            ['backend', ApplicationStatus::NotRetained, 33, 0],
            ['devops', ApplicationStatus::NotRetained, 30, 1],
            ['frontend', ApplicationStatus::InterviewDone, 21, 0],
            ['devops', ApplicationStatus::InterviewDone, 19, 1],
            ['backend', ApplicationStatus::InterviewConfirmed, 9, 0],
            ['frontend', ApplicationStatus::InterviewConfirmed, 8, 1],
            ['devops', ApplicationStatus::InterviewConfirmed, 7, 0],
            ['support', ApplicationStatus::InterviewConfirmed, 6, 2],
            ['frontend', ApplicationStatus::CounterProposed, 6, 0],
            ['support', ApplicationStatus::CounterProposed, 5, 1],
            ['backend', ApplicationStatus::InterviewProposed, 5, 0],
            ['devops', ApplicationStatus::InterviewProposed, 4, 1],
            ['support', ApplicationStatus::InterviewProposed, 4, 0],
            ['frontend', ApplicationStatus::Accepted, 3, 0],
            ['support', ApplicationStatus::Accepted, 3, 0],
            ['backend', ApplicationStatus::Rejected, 25, 0],
            ['data', ApplicationStatus::Rejected, 22, 0],
            ['frontend', ApplicationStatus::Rejected, 12, 0],
            ['devops', ApplicationStatus::FirstOpinionGiven, 3, 0],
            ['backend', ApplicationStatus::FirstOpinionGiven, 2, 0],
            ['support', ApplicationStatus::FirstOpinionGiven, 2, 0],
            ['frontend', ApplicationStatus::Pending, 2, 0],
            ['devops', ApplicationStatus::Pending, 1, 0],
            ['support', ApplicationStatus::Pending, 1, 0],
            ['backend', ApplicationStatus::Pending, 0, 0],
            ['data', ApplicationStatus::Withdrawn, 28, 0],
            ['frontend', ApplicationStatus::Withdrawn, 10, 0],
        ];

        foreach ($plan as $i => [$job, $target, $daysAgo, $rounds]) {
            $candidate = $candidates[$i % count($candidates)];
            $start = $realNow->subDays($daysAgo)->setTime(9 + $i % 9, ($i * 7) % 60);
            $this->advance($jobs[$job], $candidate, $target, $start, $rounds, $realNow);
        }

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    private function createStaffAndSectors(): void
    {
        $person = fn (string $name, string $username, string $discordId, Role ...$roles) => tap(
            User::updateOrCreate(['discord_id' => $discordId], [
                'name' => $name,
                'discord_username' => $username,
                'email' => $username.'@example.test',
            ]),
            fn (User $user) => $user->syncRoles(array_map(fn (Role $r) => $r->value, [Role::Member, ...$roles])),
        );

        $this->staff = [
            'admin' => $person('Alex Martin', 'alex.admin', '100000000000000001', Role::Admin),
            'hr' => $person('Camille Laurent', 'camille.drh', '100000000000000002', Role::Hr),
            'direction' => $person('Julien Morel', 'julien.direction', '100000000000000003', Role::Direction),
            'cto' => $person('Sofia Benali', 'sofia.cto', '100000000000000004', Role::Direction),
            'manager_dev' => $person('Paul Weber', 'paul.dev', '100000000000000005', Role::SectorManager),
            'manager_cloud' => $person('Inès Garnier', 'ines.cloud', '100000000000000006', Role::SectorManager),
            'manager_data' => $person('Hugo Lefèvre', 'hugo.data', '100000000000000007', Role::SectorManager),
        ];

        $sectors = [
            'dev' => ['Développement', 'Applications web et mobiles : back-end Laravel, front-end Vue.js, API.', 'manager_dev'],
            'cloud' => ['Plateforme & Cloud', 'Infrastructure Kubernetes, CI/CD, observabilité et support utilisateurs.', 'manager_cloud'],
            'data' => ['Data & IA', 'Pipelines de données, entrepôt analytique et modèles de machine learning.', 'manager_data'],
        ];

        foreach ($sectors as $key => [$name, $description, $manager]) {
            $this->sectors[$key] = Sector::updateOrCreate(['name' => $name], [
                'description' => $description,
                'manager_id' => $this->staff[$manager]->id,
            ]);
            $this->staff[$manager]->update(['sector_id' => $this->sectors[$key]->id]);
        }
    }

    /**
     * @return array<string, JobPost>
     */
    private function createJobPosts(CarbonImmutable $now): array
    {
        $posts = [
            'backend' => ['dev', 'Développeur·se Backend Laravel', 'CDI', 'Paris · hybride (2 j/sem.)', 3, <<<'MD'
                Vous rejoignez l'équipe produit pour faire évoluer notre plateforme SaaS.

                ## Missions
                - Concevoir et maintenir des API REST en **Laravel 12 / PHP 8.3**
                - Écrire des tests (Pest) et participer aux revues de code
                - Optimiser les requêtes PostgreSQL et les files d'attente

                ## Profil
                - 3 ans d'expérience en PHP moderne
                - À l'aise avec Git, Docker et l'intégration continue
                MD],
            'frontend' => ['dev', 'Développeur·se Front-end Vue.js', 'CDI', 'Lyon · télétravail partiel', 2, <<<'MD'
                Vous construisez les interfaces de nos applications métier.

                ## Missions
                - Développer des composants **Vue 3 / TypeScript** accessibles
                - Collaborer avec les designers sur le design system
                - Mesurer et améliorer les performances (Core Web Vitals)

                ## Profil
                - Bonne maîtrise de TypeScript et de Tailwind CSS
                - Sensibilité UX et accessibilité (RGAA)
                MD],
            'devops' => ['cloud', 'Ingénieur·e DevOps / SRE', 'CDI', 'Full remote (France)', 2, <<<'MD'
                Vous garantissez la fiabilité de notre plateforme.

                ## Missions
                - Opérer nos clusters **Kubernetes (K3s)** et l'infrastructure as code (Terraform)
                - Maintenir les pipelines CI/CD GitLab
                - Mettre en place l'observabilité (Prometheus, Grafana, Loki)

                ## Profil
                - Expérience en astreinte et gestion d'incidents
                - Culture du post-mortem sans reproche
                MD],
            'data' => ['data', 'Data Engineer', 'CDI', 'Paris', 2, <<<'MD'
                Vous industrialisez nos pipelines de données.

                ## Missions
                - Concevoir des pipelines **Python / dbt / Airflow**
                - Modéliser l'entrepôt analytique PostgreSQL
                - Garantir la qualité et la traçabilité des données

                ## Profil
                - SQL avancé, Python, notions de MLOps appréciées
                MD],
            'support' => ['cloud', 'Technicien·ne support N2', 'Alternance', 'Nantes · sur site', 2, <<<'MD'
                Vous accompagnez nos utilisateurs et résolvez les incidents de niveau 2.

                ## Missions
                - Diagnostiquer et documenter les incidents (Jira Service Management)
                - Rédiger la base de connaissances
                - Remonter les irritants à l'équipe produit

                ## Profil
                - Formation Bac+2/3 en informatique, sens du service
                MD],
        ];

        $jobs = [];
        foreach ($posts as $key => [$sector, $title, $contract, $location, $positions, $description]) {
            $jobs[$key] = JobPost::updateOrCreate(['title' => $title], [
                'sector_id' => $this->sectors[$sector]->id,
                'description' => $description,
                'contract_type' => $contract,
                'location' => $location,
                'positions_count' => $positions,
                'status' => JobPostStatus::Open,
                'opens_at' => $now->subDays(60),
                'closes_at' => $now->addDays(45),
                'created_by' => $this->staff['direction']->id,
            ]);
        }

        return $jobs;
    }

    /**
     * @return list<User>
     */
    private function createCandidates(int $count): array
    {
        return collect(range(1, $count))
            ->map(fn (int $i) => User::factory()->member()->create([
                'discord_id' => (string) (200000000000000000 + $i),
                'discord_username' => 'candidat'.$i,
            ]))
            ->all();
    }

    /**
     * Fait avancer une candidature jusqu'au statut cible, étape par étape, à des dates crédibles.
     */
    private function advance(JobPost $job, User $candidate, ApplicationStatus $target, CarbonImmutable $at, int $rounds, CarbonImmutable $realNow): void
    {
        $w = $this->workflow;
        $manager = $job->sector->manager;
        $director = mt_rand(0, 1) ? $this->staff['direction'] : $this->staff['cto'];
        $clock = $at;
        $travel = function (CarbonImmutable $to) use (&$clock) {
            // Heures de bureau : une action « de nuit » est reportée au lendemain matin.
            if ($to->hour < 8 || $to->hour >= 20) {
                $to = ($to->hour >= 20 ? $to->addDay() : $to)->setTime(8 + $to->minute % 3, $to->minute);
            }
            $clock = $to;
            Carbon::setTestNow($to);
            CarbonImmutable::setTestNow($to);
        };

        $travel($clock);
        $application = $w->submit($candidate, $job->fresh(), [
            'motivation' => fake()->randomElement([
                'Votre stack et votre culture du test me parlent beaucoup ; je cherche une équipe où la qualité de code compte.',
                'Je souhaite rejoindre une équipe produit à taille humaine et contribuer à une plateforme utilisée au quotidien.',
                'Passionné·e par l\'open source, j\'aimerais travailler sur des sujets d\'architecture et de performance.',
            ]),
            'experience' => fake()->randomElement([
                '3 ans chez un éditeur SaaS (Laravel, Vue, PostgreSQL). Mise en place de Pest et de la CI.',
                '5 ans en ESN puis 2 ans en startup : API REST, Docker, Kubernetes, astreintes.',
                'Alternance de 2 ans en support applicatif, projets perso sur GitHub (Python, Go).',
            ]),
            'availability' => fake()->randomElement(['Immédiate', 'Préavis de 1 mois', 'Préavis de 3 mois', 'Dès janvier']),
        ]);

        $step = function (float $hours) use (&$clock, $travel): void {
            $travel($clock->addMinutes((int) ($hours * 60)));
        };

        if ($target === ApplicationStatus::Pending) {
            return;
        }

        if ($target === ApplicationStatus::Withdrawn) {
            $step(30);
            $w->withdraw($application->fresh(), $candidate);

            return;
        }

        $step(mt_rand(4, 30));
        $positive = ! in_array($target, [ApplicationStatus::Rejected, ApplicationStatus::NotRetained], true) || mt_rand(0, 2) === 0;
        $w->giveFirstOpinion($application->fresh(), $manager, $positive ? OpinionValue::Positive : fake()->randomElement([OpinionValue::Reserved, OpinionValue::Negative]), $positive
            ? 'Profil cohérent avec le poste, expérience pertinente sur notre stack.'
            : 'Expérience un peu éloignée de nos besoins actuels.');

        if ($target === ApplicationStatus::FirstOpinionGiven) {
            return;
        }

        $step(mt_rand(6, 40));
        if ($target === ApplicationStatus::Rejected) {
            $w->reject($application->fresh(), $director, fake()->randomElement([
                'Profil trop junior pour les responsabilités du poste.',
                'Compétences attendues sur Kubernetes absentes du dossier.',
                'Nous avons retenu des profils plus proches de notre stack.',
            ]));

            return;
        }

        $w->accept($application->fresh(), $director);
        if ($target === ApplicationStatus::Accepted) {
            return;
        }

        // Négociation : le dernier créneau des entretiens « confirmés » tombe dans les 7 prochains jours.
        $step(mt_rand(3, 20));
        $participants = [$director->id, ...($manager->can('interviews.manage') ? [$manager->id] : [])];
        $slotAt = function (int $plusDays, int $hour) use (&$clock): CarbonImmutable {
            return $clock->addDays($plusDays)->setTime($hour, mt_rand(0, 1) ? 0 : 30);
        };
        $w->proposeInterview($application->fresh(), $director, $slotAt(mt_rand(2, 4), mt_rand(9, 16)), fake()->randomElement([30, 45, 60]), fake()->randomElement([
            'Salon vocal Discord #entretiens', 'https://meet.example.com/recrutement', 'Bureaux — 12 rue de la Paix, salle Turing',
        ]), $participants);

        for ($r = 0; $r < $rounds; $r++) {
            $step(mt_rand(5, 20));
            $w->candidateRefuseSlot($application->fresh(), $candidate, fake()->randomElement([
                'Je suis en mise en production ce jour-là.',
                'Rendez-vous médical, impossible de décaler.',
                'Je suis en déplacement chez un client.',
            ]), $slotAt(mt_rand(3, 5), mt_rand(9, 17)));

            if ($target === ApplicationStatus::CounterProposed && $r === $rounds - 1) {
                return;
            }

            $step(mt_rand(3, 12));
            $w->refuseCounterProposal($application->fresh(), $director, fake()->randomElement([
                'Salle et participants indisponibles à cet horaire.',
                'Le responsable technique est en congés ce jour-là.',
            ]), $slotAt(mt_rand(2, 4), mt_rand(9, 16)));
        }

        if ($target === ApplicationStatus::CounterProposed) {
            $step(mt_rand(5, 20));
            $w->candidateRefuseSlot($application->fresh(), $candidate, 'Je suis en sprint review à cette heure-là.', $slotAt(3, 10));

            return;
        }

        if ($target === ApplicationStatus::InterviewProposed) {
            return;
        }

        $step(mt_rand(2, 10));
        $slot = $w->candidateAcceptSlot($application->fresh(), $candidate);

        if ($target === ApplicationStatus::InterviewConfirmed) {
            // Entretien à venir : on déplace le créneau confirmé dans les 7 prochains jours (réels).
            $slot->forceFill(['starts_at' => $realNow->addDays(mt_rand(1, 6))->setTime(mt_rand(9, 16), 0)])->save();

            return;
        }

        $travel($slot->starts_at->toImmutable()->addMinutes($slot->duration_minutes + 20));
        $w->finalizeReport($application->fresh(), $director, $this->report());

        foreach ($participants as $participantId) {
            $step(1);
            $good = $target === ApplicationStatus::Hired || mt_rand(0, 2) === 0;
            $w->giveInterviewOpinion($application->fresh(), User::find($participantId), $good ? OpinionValue::Positive : fake()->randomElement([OpinionValue::Reserved, OpinionValue::Negative]), $good
                ? 'Très bon échange, raisonnement clair sur les choix d\'architecture.'
                : 'Bases solides mais manque de recul sur la mise en production.');
        }

        if ($target === ApplicationStatus::InterviewDone) {
            return;
        }

        $step(mt_rand(20, 50));
        $hired = $target === ApplicationStatus::Hired;
        $w->giveHrOpinion($application->fresh(), $this->staff['hr'], $hired ? OpinionValue::Positive : OpinionValue::Negative, $hired
            ? 'Compte-rendu et avis concordants : recrutement recommandé.'
            : 'Avis d\'entretien réservés : nous ne donnons pas suite.');
        $step(1);
        $w->validateRecruitment($application->fresh(), $this->staff['hr'], $hired);
    }

    private function report(): string
    {
        return '<h2>Déroulement</h2>'
            .'<ul><li>Présentation de l\'équipe, du produit et de la stack.</li>'
            .'<li>Parcours du candidat : projets marquants, rôle dans l\'équipe.</li>'
            .'<li>Exercice : conception d\'une API de réservation (modèle de données, files d\'attente, tests).</li></ul>'
            .'<h2>Questions et réponses</h2>'
            .'<p><strong>Comment fiabiliser un déploiement ?</strong> Réponse structurée : feature flags, migrations rétrocompatibles, rollback.</p>'
            .'<p><strong>Gestion d\'un incident en production ?</strong> Bonne approche : communication, mitigation, post-mortem.</p>'
            .'<h2>Remarques</h2><p>'.fake()->randomElement([
                'Candidat·e à l\'aise, curieux·se, bonnes questions sur nos pratiques de revue de code.',
                'Bon niveau technique ; point de vigilance sur l\'expérience en astreinte.',
                'Communication claire, quelques hésitations sur les tests d\'intégration.',
            ]).'</p>';
    }
}
