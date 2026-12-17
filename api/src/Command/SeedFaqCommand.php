<?php

namespace App\Command;

use App\Entity\FaqItem;
use App\Entity\FaqTranslation;
use App\Repository\FaqItemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:content:seed-faq', description: 'Create the initial bilingual published FAQ entries without replacing existing content.')]
final class SeedFaqCommand extends Command
{
    /** @var array<string, array{en: array{question: string, answer: string}, fr: array{question: string, answer: string}}> */
    private const ENTRIES = [
        'catalogue' => [
            'en' => ['question' => 'What can I find in the shop?', 'answer' => 'Browse the products currently listed in our online catalogue. Product details are shown on each product page. If you need more information about an item, contact us before placing your order.'],
            'fr' => ['question' => 'Que puis-je trouver dans la boutique ?', 'answer' => 'Parcourez les produits actuellement présentés dans notre catalogue en ligne. Les détails sont indiqués sur chaque fiche produit. Si vous avez besoin d’une précision sur un article, contactez-nous avant de commander.'],
        ],
        'location' => [
            'en' => ['question' => 'Where is Blossom Treasure Cosmetics based?', 'answer' => 'Blossom Treasure Cosmetics is an online shop based in Cotonou, Benin.'],
            'fr' => ['question' => 'Où se trouve Blossom Treasure Cosmetics ?', 'answer' => 'Blossom Treasure Cosmetics est une boutique en ligne basée à Cotonou, au Bénin.'],
        ],
        'destinations' => [
            'en' => ['question' => 'Where do you deliver?', 'answer' => 'We deliver in Benin and ship to Nigeria, Ghana, Togo, Côte d’Ivoire and other destinations. Please contact us to confirm delivery availability for your location before ordering.'],
            'fr' => ['question' => 'Où livrez-vous ?', 'answer' => 'Nous livrons au Bénin et expédions vers le Nigeria, le Ghana, le Togo, la Côte d’Ivoire et d’autres destinations. Contactez-nous pour confirmer la disponibilité de la livraison dans votre zone avant de commander.'],
        ],
        'orders' => [
            'en' => ['question' => 'How do I place an order?', 'answer' => 'Orders are placed on shopeverythingblossom.com. Add the products you want to your cart and follow the instructions shown by the shop. If checkout is temporarily unavailable, contact us for help.'],
            'fr' => ['question' => 'Comment passer une commande ?', 'answer' => 'Les commandes se passent sur shopeverythingblossom.com. Ajoutez les produits souhaités au panier et suivez les instructions affichées par la boutique. Si le paiement est temporairement indisponible, contactez-nous.'],
        ],
        'delivery-cost' => [
            'en' => ['question' => 'Are delivery costs included in the online payment?', 'answer' => 'No. Delivery arrangements and their cost are agreed with you after the order. The online payment covers the products and any discount shown at checkout; it does not include a delivery charge.'],
            'fr' => ['question' => 'Les frais de livraison sont-ils inclus dans le paiement en ligne ?', 'answer' => 'Non. Les modalités et le montant de la livraison sont convenus avec vous après la commande. Le paiement en ligne couvre les produits et les réductions affichées au paiement ; il n’inclut pas les frais de livraison.'],
        ],
        'payment' => [
            'en' => ['question' => 'Which payment methods can I use?', 'answer' => 'The payment methods available for your order are shown at checkout. Please use only the payment options presented by the shop.'],
            'fr' => ['question' => 'Quels moyens de paiement puis-je utiliser ?', 'answer' => 'Les moyens de paiement disponibles pour votre commande sont affichés au moment du paiement. Utilisez uniquement les options proposées par la boutique.'],
        ],
        'contact' => [
            'en' => ['question' => 'How can I contact you about a product or order?', 'answer' => 'Message us on WhatsApp at +229 01 51 31 39 44 or email ebereemmanuel072@gmail.com. Please include your order reference if your question is about an order.'],
            'fr' => ['question' => 'Comment vous contacter au sujet d’un produit ou d’une commande ?', 'answer' => 'Écrivez-nous sur WhatsApp au +229 01 51 31 39 44 ou par e-mail à ebereemmanuel072@gmail.com. Pour une question sur une commande, ajoutez sa référence à votre message.'],
        ],
        'returns' => [
            'en' => ['question' => 'What should I do if I have a question about a return or refund?', 'answer' => 'Contact us before sending an item back or assuming that a refund is available. We will review your order and confirm the applicable options with you.'],
            'fr' => ['question' => 'Que faire si j’ai une question sur un retour ou un remboursement ?', 'answer' => 'Contactez-nous avant de renvoyer un article ou de considérer qu’un remboursement est possible. Nous examinerons votre commande et vous confirmerons les options applicables.'],
        ],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FaqItemRepository $faqItems,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $existingByEnglishQuestion = [];

        foreach ($this->faqItems->findAll() as $faqItem) {
            foreach ($faqItem->getTranslations() as $translation) {
                if ($translation->getLocale() === 'en') {
                    $existingByEnglishQuestion[$this->normalizeQuestion($translation->getQuestion())] = $faqItem;
                    break;
                }
            }
        }

        $created = 0;
        $preserved = 0;
        foreach (array_values(self::ENTRIES) as $index => $entry) {
            $identity = $this->normalizeQuestion($entry['en']['question']);
            $faqItem = $existingByEnglishQuestion[$identity] ?? null;
            if ($faqItem !== null) {
                // Existing entries may have been edited or unpublished by the owner. Never overwrite them.
                ++$preserved;
                continue;
            }

            $item = new FaqItem(($index + 1) * 10);
            foreach (['en', 'fr'] as $locale) {
                $translation = $entry[$locale];
                $item->addTranslation(new FaqTranslation($locale, $translation['question'], $translation['answer']));
            }
            $item->setPublished(true);
            $this->entityManager->persist($item);
            ++$created;
        }

        if ($created > 0) {
            $this->entityManager->flush();
        }

        $io->success(sprintf('%d FAQ entries created and published; %d existing entries preserved.', $created, $preserved));
        $io->note('The command is safe to rerun: it does not replace existing answers or publication settings.');

        return Command::SUCCESS;
    }

    private function normalizeQuestion(string $question): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $question) ?? $question));
    }
}
