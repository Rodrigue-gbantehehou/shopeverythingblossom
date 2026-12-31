<?php

namespace App\Command;

use App\Payment\FeexPayProviderDefinition;
use App\Service\CommerceSettingsService;
use App\Service\OrderAlertSettingsService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Finds which "Pay with Bank" request FeexPay accepts. Run by the shop owner only: the requests are real, but nobody pays them.
 * One request at a time, stopped at the first one accepted. Keys, e-mail addresses and payment links are never shown.
 */
#[AsCommand(name: 'app:feexpay:check-pay-with-bank', description: 'Cherche quelle demande « Pay with Bank » (Nigeria) FeexPay accepte.')]
final class CheckPayWithBankCommand extends Command
{
    private const RETURN_URL = 'https://shopeverythingblossom.com/fr';

    public function __construct(
        private readonly FeexPayProviderDefinition $gateway,
        private readonly CommerceSettingsService $commerce,
        private readonly OrderAlertSettingsService $alerts,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('email', null, InputOption::VALUE_REQUIRED, 'Adresse e-mail transmise à FeexPay (par défaut : adresse des alertes de commande)');
        $this->addOption('pause', null, InputOption::VALUE_REQUIRED, 'Secondes entre deux demandes', '5');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getOption('email') ?? $this->alerts->get()['recipients'][0] ?? '';
        if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $io->error('Aucune adresse e-mail valide. Ajoutez --email=votre-adresse.');

            return Command::INVALID;
        }
        $credentials = $this->commerce->credentialsForProvider(FeexPayProviderDefinition::CODE);
        if (($credentials['apiKey'] ?? '') === '' || ($credentials['shopId'] ?? '') === '' || !isset($credentials['sandbox'])) {
            $io->error('Les réglages FeexPay sont incomplets sur cette machine.');

            return Command::FAILURE;
        }

        $attempts = $this->attempts($email);
        $io->title('Diagnostic « Pay with Bank » (Nigeria)');
        $io->text([
            sprintf('Environnement FeexPay : %s.', $credentials['sandbox'] === '1' ? 'test (sandbox)' : 'réel'),
            sprintf('Jusqu’à %d demandes, une à la fois. Arrêt dès que l’une est acceptée.', count($attempts)),
            'Ce sont de vraies demandes de paiement, mais personne ne les paie : rien n’est débité',
            'tant que personne ne valide sur la page de la banque. Aucune commande n’est créée.',
            'Un nom fictif et l’adresse e-mail de la boutique sont transmis à FeexPay.',
        ]);
        if (!$input->isInteractive() || !$io->confirm('Envoyer ces demandes ?', false)) {
            $io->text('Rien n’a été envoyé.');

            return Command::SUCCESS;
        }

        $report = [];
        foreach ($attempts as $index => $attempt) {
            if ($index > 0) sleep(max(0, min(60, (int) $input->getOption('pause'))));
            $time = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Porto-Novo')))->format('d/m/Y H:i:s');
            $what = sprintf('%s, %s (%s), %d NGN, %s', $time, $attempt['bank'], $attempt['payload']['bank_code'], $attempt['payload']['amount'], $attempt['fields']);
            $io->section(sprintf('Essai %d sur %d', $index + 1, count($attempts)));
            $io->text($what);
            $answer = $this->gateway->probePayWithBank($attempt['payload'], $credentials);
            if ($answer === null) {
                $io->warning('FeexPay n’a pas répondu à temps. Le résultat de cette demande est inconnu : j’arrête ici, sans autre envoi.');

                return Command::FAILURE;
            }
            $io->text([$answer['detail'], 'Référence : '.($answer['reference'] ?? 'aucune'), $answer['link'] ? 'Lien de paiement : lien reçu' : 'Lien de paiement : aucun']);
            $report[] = '- '.$what.' : '.$answer['detail'].($answer['reference'] !== null ? ', référence '.$answer['reference'] : '');
            if ($answer['link']) {
                $io->success(['DEMANDE ACCEPTÉE à l’essai '.($index + 1).'.', $attempt['meaning'], 'Ne payez pas cette demande. Transmettez ce résultat pour corriger le site.']);

                return Command::SUCCESS;
            }
            if ($answer['reference'] !== null) {
                $io->warning('FeexPay a créé la demande mais n’a pas donné de lien utilisable : j’arrête ici. Transmettez ce résultat.');

                return Command::FAILURE;
            }
        }

        $io->error('TOUT EST REFUSÉ, à transmettre à FeexPay.');
        $io->writeln(['Texte à copier :', '', 'Bonjour, sur ma boutique, Pay with Bank Nigeria (pay_with_bank_ng, API v2) refuse toutes mes demandes, même celles qui suivent l’exemple de votre documentation. Bank Transfer Nigeria est accepté.', 'Essais, heure du Bénin, redirect_url '.self::RETURN_URL.' :', ...$report, 'Pouvez-vous me donner l’erreur exacte de votre partenaire, et activer Pay with Bank et ses banques pour ma boutique ? Merci.']);

        return Command::FAILURE;
    }

    /** @return list<array{bank: string, fields: string, meaning: string, payload: array<string, int|string>}> */
    private function attempts(string $email): array
    {
        $attempt = static function (string $bank, string $code, int $amount, bool $customer, string $meaning) use ($email): array {
            return ['bank' => $bank, 'fields' => $customer ? 'avec nom et e-mail' : 'champs minimaux', 'meaning' => $meaning, 'payload' => ['amount' => $amount, 'bank_code' => $code, 'redirect_url' => self::RETURN_URL]
                + ($customer ? ['first_name' => 'Client', 'last_name' => 'Test', 'email' => $email] : [])];
        };

        return [
            $attempt('PalmPay', '100033', 1000, true, 'Différences avec le site : adresse de retour publique, 1000 NGN au lieu de 223, ni description ni callback_info.'),
            $attempt('PalmPay', '100033', 5000, true, 'Le montant compte : 1000 NGN refusé, 5000 NGN accepté.'),
            $attempt('Opay', '100004', 1000, true, 'PalmPay est refusé mais Opay passe avec le code 100004 de la documentation.'),
            $attempt('Opay', '305', 1000, true, 'PalmPay est refusé mais Opay passe avec le code 305 de la liste FeexPay, pas avec 100004.'),
            $attempt('PalmPay', '100033', 1000, false, 'Le nom ou l’e-mail bloque : la demande passe avec les champs minimaux.'),
        ];
    }
}
