<?php

declare(strict_types=1);

namespace App\Shared\Command;

use App\Shared\Config\AppConfig;
use App\Shared\Entite\Utilisateur;
use App\Shared\Enum\RoleAcces;
use App\Shared\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée les comptes par défaut (un par métier) s'ils n'existent pas encore. Idempotente.
 *
 * Remplace l'ancien écouteur `kernel.request` qui faisait jusqu'à 7 SELECT à chaque requête HTTP.
 * À lancer à l'installation et après chaque déploiement d'un environnement de dev ou de recette.
 */
#[AsCommand(
    name: 'app:comptes-defaut:assurer',
    description: 'Crée les comptes par défaut manquants (administrateur, agents et chefs SR/SP/SOF).',
)]
final class AssurerComptesDefautCommand extends Command
{
    /**
     * @var list<array{matricule: string, email: string, nom: string, prenom: string, roles: list<RoleAcces>}>
     */
    private const COMPTES_PAR_DEFAUT = [
        ['matricule' => '999070G', 'email' => '999070G@gespof.local', 'nom' => 'Administrateur', 'prenom' => 'Système', 'roles' => [RoleAcces::ADMINISTRATEUR]],
        ['matricule' => '999070', 'email' => '999070@gespof.local', 'nom' => 'Agent', 'prenom' => 'Service Règlement', 'roles' => [RoleAcces::AGENT_SR]],
        ['matricule' => '999070B', 'email' => '999070B@gespof.local', 'nom' => 'Chef', 'prenom' => 'Service Règlement', 'roles' => [RoleAcces::CHEF_SR]],
        ['matricule' => '999071', 'email' => '999071@gespof.local', 'nom' => 'Agent', 'prenom' => 'Service Prévision', 'roles' => [RoleAcces::AGENT_SP]],
        ['matricule' => '999071B', 'email' => '999071B@gespof.local', 'nom' => 'Chef', 'prenom' => 'Service Prévision', 'roles' => [RoleAcces::CHEF_SP]],
        ['matricule' => '999072', 'email' => '999072@gespof.local', 'nom' => 'Agent', 'prenom' => 'Service Opérations Financières', 'roles' => [RoleAcces::AGENT_SOF]],
        ['matricule' => '999072B', 'email' => '999072B@gespof.local', 'nom' => 'Chef', 'prenom' => 'Service Opérations Financières', 'roles' => [RoleAcces::CHEF_SOF]],
    ];

    public function __construct(
        private readonly UtilisateurRepository $utilisateurRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AppConfig $appConfig,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les comptes manquants sans les créer.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $simulation = (bool) $input->getOption('dry-run');

        if ($this->appConfig->environnement() === 'prod' && !$this->appConfig->comptesDefautAutorisesEnProd()) {
            $io->error('Création des comptes par défaut refusée en prod. Définissez GESPOF_COMPTES_DEFAUT_EN_PROD=1 pour l\'autoriser explicitement.');

            return Command::FAILURE;
        }

        $existants = $this->utilisateurRepository->trouverParMatriculesOuEmails(
            array_column(self::COMPTES_PAR_DEFAUT, 'matricule'),
            array_column(self::COMPTES_PAR_DEFAUT, 'email'),
        );
        $matriculesExistants = [];
        $emailsExistants = [];
        foreach ($existants as $utilisateur) {
            $matriculesExistants[$utilisateur->getMatricule()] = true;
            $emailsExistants[mb_strtolower($utilisateur->getEmail())] = true;
        }

        $manquants = array_values(array_filter(
            self::COMPTES_PAR_DEFAUT,
            static fn (array $c): bool => !isset($matriculesExistants[$c['matricule']])
                && !isset($emailsExistants[mb_strtolower($c['email'])]),
        ));

        $lignes = array_map(
            static fn (array $c): array => [
                $c['matricule'],
                implode(', ', array_map(static fn (RoleAcces $r): string => $r->value, $c['roles'])),
                \in_array($c, $manquants, true) ? ($simulation ? 'à créer' : 'créé') : 'déjà présent',
            ],
            self::COMPTES_PAR_DEFAUT,
        );

        if ($manquants === []) {
            $io->table(['Matricule', 'Rôle', 'État'], $lignes);
            $io->success('Tous les comptes par défaut existent déjà.');

            return Command::SUCCESS;
        }

        if ($simulation) {
            $io->table(['Matricule', 'Rôle', 'État'], $lignes);
            $io->note(sprintf('%d compte(s) à créer (simulation, rien n\'est écrit).', \count($manquants)));

            return Command::SUCCESS;
        }

        $motDePasse = $this->appConfig->comptesDefautMotDePasse();
        if ($motDePasse === '') {
            $io->error('GESPOF_COMPTES_DEFAUT_MOT_DE_PASSE est vide. Définissez-le dans .env.local (voir .env.local.example).');

            return Command::FAILURE;
        }

        foreach ($manquants as $compte) {
            $this->entityManager->persist($this->creerUtilisateur($compte, $motDePasse));
        }
        $this->entityManager->flush();

        $io->table(['Matricule', 'Rôle', 'État'], $lignes);
        $io->success(sprintf('%d compte(s) par défaut créé(s).', \count($manquants)));

        return Command::SUCCESS;
    }

    /**
     * @param array{matricule: string, email: string, nom: string, prenom: string, roles: list<RoleAcces>} $compte
     */
    private function creerUtilisateur(array $compte, string $motDePasse): Utilisateur
    {
        $utilisateur = new Utilisateur();
        $utilisateur->setMatricule($compte['matricule']);
        $utilisateur->setEmail($compte['email']);
        $utilisateur->setNom($compte['nom']);
        $utilisateur->setPrenom($compte['prenom']);
        $utilisateur->setRolesAcces($compte['roles']);
        // Accès accordés par le(s) métier(s), comme depuis l'écran d'administration (UtilisateurService::creer()).
        $utilisateur->setAcces($utilisateur->getAccesCatalogue());
        $utilisateur->setActif(true);
        $utilisateur->setConnection('connected');
        $utilisateur->setMotDePasseHash($this->passwordHasher->hashPassword($utilisateur, $motDePasse));

        return $utilisateur;
    }
}
