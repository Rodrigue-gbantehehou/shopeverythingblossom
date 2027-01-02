<?php

namespace App\Command;

use App\Entity\CmsPage;
use App\Entity\CmsPageTranslation;
use App\Repository\FaqItemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rules given by the shop on 2027-01-02. In a page body, "## " starts a heading and "- " a list entry.
 * Texts edited in the administration are kept: only missing pages, untouched drafts and initial FAQ answers are written.
 */
#[AsCommand(name: 'app:content:publish-policies', description: 'Publish the delivery, returns and terms pages and update the matching FAQ answers, without replacing edited texts.')]
final class PublishShopPoliciesCommand extends Command
{
    private const DRAFT_PREFIXES = ['DRAFT —', 'BROUILLON —'];

    private const ORDER_STEPS = [
        'en' => "## How to order in 3 steps\n\n- Step 1: choose your product and add it to your cart.\n- Step 2: pay for the product only, to confirm your order. Your order is not confirmed until the product payment is received.\n- Step 3: pay for delivery when your parcel arrives. The fee depends on your city; we will call you to confirm it before we send the parcel.",
        'fr' => "## Comment commander en 3 étapes\n\n- Étape 1 : choisissez votre produit et ajoutez-le au panier.\n- Étape 2 : payez uniquement le produit pour confirmer la commande. La commande n’est pas confirmée tant que le produit n’est pas payé.\n- Étape 3 : payez la livraison à l’arrivée du colis. Les frais dépendent de votre ville ; nous vous appelons pour les confirmer avant l’envoi.",
    ];

    private const DELIVERY = [
        'en' => "## Delivery time\n\nFrom the moment your payment is confirmed:\n\n- Benin: 24 to 48 hours.\n- Togo, Nigeria, Ghana and Côte d’Ivoire: 3 to 5 working days, Sundays not included.\n\n## Estimated delivery fees\n\nDelivery fees are paid when the parcel arrives. They are not included in the online payment.\n\n- Cotonou: 1,000 to 1,500 FCFA\n- Calavi and Porto-Novo: 1,500 to 2,000 FCFA\n- Lomé: 2,500 to 4,000 FCFA\n- Lagos: 5,000 to 8,000 NGN\n- Accra: 50 to 80 GHS\n- Abidjan: 5,000 to 8,000 FCFA\n\nKeep your phone on: the delivery person will call you on the day of delivery.",
        'fr' => "## Délai de livraison\n\nÀ partir de la confirmation du paiement :\n\n- Bénin : 24 à 48 heures.\n- Togo, Nigeria, Ghana et Côte d’Ivoire : 3 à 5 jours ouvrables, dimanche non compté.\n\n## Frais de livraison estimés\n\nLes frais de livraison se paient à l’arrivée du colis. Ils ne sont pas compris dans le paiement en ligne.\n\n- Cotonou : 1 000 à 1 500 FCFA\n- Calavi et Porto-Novo : 1 500 à 2 000 FCFA\n- Lomé : 2 500 à 4 000 FCFA\n- Lagos : 5 000 à 8 000 NGN\n- Accra : 50 à 80 GHS\n- Abidjan : 5 000 à 8 000 FCFA\n\nGardez votre téléphone allumé : le livreur vous appelle le jour de la livraison.",
    ];

    private const AFTER_SALE = [
        'en' => "## Cancellation\n\n- Within 2 hours of payment: you can cancel. We refund the product price, minus the mobile money or transfer fees.\n- After 2 hours, once preparation has started, or after dispatch: the order can no longer be cancelled.\n- If you refuse to pay the delivery fee when the parcel arrives, the product is not refunded.\n\n## Refund\n\nA refund or replacement is possible only within 24 hours of delivery, if the product arrived damaged, wrong or expired.\n\n- Send us a video of the unopened product on WhatsApp within 24 hours.\n- There is no refund for an opened or used product, a change of mind, or delivery fees.\n- Only the product price is refunded, by mobile money or transfer, within 2 to 3 working days after we confirm the refund.\n\n## Replacement\n\n- A wrong or damaged product is replaced free of charge, with no new delivery fee.\n- If the problem comes from a wrong address or a missed delivery, the customer pays for delivery again.\n- Report the problem within 24 hours, with a video.\n- The replacement is sent within 48 hours in Benin, and within 3 to 5 working days for Togo, Nigeria, Ghana and Côte d’Ivoire.",
        'fr' => "## Annulation\n\n- Dans les 2 heures après le paiement : l’annulation est possible. Nous remboursons le prix du produit, moins les frais de mobile money ou de transfert.\n- Après 2 heures, quand la préparation a commencé, ou après l’envoi : la commande ne peut plus être annulée.\n- Si vous refusez de payer la livraison à l’arrivée du colis, le produit n’est pas remboursé.\n\n## Remboursement\n\nUn remboursement ou un remplacement est possible uniquement dans les 24 heures après la livraison, si le produit est arrivé endommagé, erroné ou expiré.\n\n- Envoyez-nous une vidéo du produit non ouvert sur WhatsApp dans les 24 heures.\n- Aucun remboursement pour un produit ouvert ou utilisé, un changement d’avis ou les frais de livraison.\n- Seul le prix du produit est remboursé, par mobile money ou virement, sous 2 à 3 jours ouvrables après confirmation.\n\n## Remplacement\n\n- Un produit erroné ou endommagé est remplacé gratuitement, sans nouveaux frais de livraison.\n- Si le problème vient d’une mauvaise adresse ou d’une livraison manquée, le client paie à nouveau la livraison.\n- Signalez le problème dans les 24 heures, avec une vidéo.\n- Le remplacement est envoyé sous 48 heures au Bénin, et sous 3 à 5 jours ouvrables pour le Togo, le Nigeria, le Ghana et la Côte d’Ivoire.",
    ];

    private const ACCEPTANCE = [
        'en' => 'By paying, you agree to this policy.',
        'fr' => 'En payant, vous acceptez cette politique.',
    ];

    /** @var array<string, array<string, array{title: string, parts: list<string>, seoDescription: string}>> */
    private const PAGES = [
        'shipping' => [
            'en' => ['title' => 'Ordering and delivery', 'parts' => [self::ORDER_STEPS['en'], self::DELIVERY['en'], self::ACCEPTANCE['en']], 'seoDescription' => 'How to order, delivery times and estimated delivery fees in Benin, Togo, Nigeria, Ghana and Côte d’Ivoire.'],
            'fr' => ['title' => 'Commande et livraison', 'parts' => [self::ORDER_STEPS['fr'], self::DELIVERY['fr'], self::ACCEPTANCE['fr']], 'seoDescription' => 'Comment commander, délais et frais de livraison estimés au Bénin, au Togo, au Nigeria, au Ghana et en Côte d’Ivoire.'],
        ],
        'returns' => [
            'en' => ['title' => 'Cancellation, refund and replacement', 'parts' => [self::AFTER_SALE['en'], self::ACCEPTANCE['en']], 'seoDescription' => 'When an order can be cancelled, refunded or replaced, and how to report a problem within 24 hours.'],
            'fr' => ['title' => 'Annulation, remboursement et remplacement', 'parts' => [self::AFTER_SALE['fr'], self::ACCEPTANCE['fr']], 'seoDescription' => 'Quand une commande peut être annulée, remboursée ou remplacée, et comment signaler un problème dans les 24 heures.'],
        ],
        'terms' => [
            'en' => ['title' => 'Terms of use and sale', 'parts' => ['These terms apply to orders placed on shopeverythingblossom.com.', self::ORDER_STEPS['en'], self::DELIVERY['en'], self::AFTER_SALE['en'], self::ACCEPTANCE['en']], 'seoDescription' => 'Terms for orders on shopeverythingblossom.com: ordering, delivery, cancellation, refund and replacement.'],
            'fr' => ['title' => 'Conditions d’utilisation et de vente', 'parts' => ['Ces conditions s’appliquent aux commandes passées sur shopeverythingblossom.com.', self::ORDER_STEPS['fr'], self::DELIVERY['fr'], self::AFTER_SALE['fr'], self::ACCEPTANCE['fr']], 'seoDescription' => 'Conditions des commandes sur shopeverythingblossom.com : commande, livraison, annulation, remboursement et remplacement.'],
        ],
    ];

    /** Current FAQ answers on these subjects, also used by app:content:seed-faq. */
    public const FAQ = [
        'destinations' => [
            'en' => 'We deliver in Benin within 24 to 48 hours, and in Togo, Nigeria, Ghana and Côte d’Ivoire within 3 to 5 working days (Sundays not included), once your payment is confirmed.',
            'fr' => 'Nous livrons au Bénin en 24 à 48 heures, et au Togo, au Nigeria, au Ghana et en Côte d’Ivoire en 3 à 5 jours ouvrables (dimanche non compté), après confirmation du paiement.',
        ],
        'orders' => [
            'en' => 'Choose your product and add it to your cart. Then pay for the product only: your order is not confirmed until this payment is received. You pay for delivery when your parcel arrives.',
            'fr' => 'Choisissez votre produit et ajoutez-le au panier. Payez ensuite uniquement le produit : la commande n’est pas confirmée sans ce paiement. La livraison se paie à l’arrivée du colis.',
        ],
        'delivery-cost' => [
            'en' => 'No. The online payment covers the product only. You pay for delivery when your parcel arrives. The fee depends on your city, and we will call you to confirm it before we send the parcel.',
            'fr' => 'Non. Le paiement en ligne couvre uniquement le produit. La livraison se paie à l’arrivée du colis. Les frais dépendent de votre ville et nous vous appelons pour les confirmer avant l’envoi.',
        ],
        'returns' => [
            'en' => 'If the product arrived damaged, wrong or expired, send us a video of the unopened product on WhatsApp within 24 hours of delivery. There is no refund for an opened or used product, a change of mind, or delivery fees. An order can be cancelled within 2 hours of payment.',
            'fr' => 'Si le produit est arrivé endommagé, erroné ou expiré, envoyez-nous une vidéo du produit non ouvert sur WhatsApp dans les 24 heures après la livraison. Aucun remboursement pour un produit ouvert ou utilisé, un changement d’avis ou les frais de livraison. Une commande peut être annulée dans les 2 heures après le paiement.',
        ],
    ];

    /** Initial answers of app:content:seed-faq before 2027-01-02: the only ones this command replaces. */
    private const PREVIOUS_FAQ = [
        'destinations' => [
            'en' => 'We deliver in Benin and ship to Nigeria, Ghana, Togo, Côte d’Ivoire and other destinations. Please contact us to confirm delivery availability for your location before ordering.',
            'fr' => 'Nous livrons au Bénin et expédions vers le Nigeria, le Ghana, le Togo, la Côte d’Ivoire et d’autres destinations. Contactez-nous pour confirmer la disponibilité de la livraison dans votre zone avant de commander.',
        ],
        'orders' => [
            'en' => 'Orders are placed on shopeverythingblossom.com. Add the products you want to your cart and follow the instructions shown by the shop. If checkout is temporarily unavailable, contact us for help.',
            'fr' => 'Les commandes se passent sur shopeverythingblossom.com. Ajoutez les produits souhaités au panier et suivez les instructions affichées par la boutique. Si le paiement est temporairement indisponible, contactez-nous.',
        ],
        'delivery-cost' => [
            'en' => 'No. Delivery arrangements and their cost are agreed with you after the order. The online payment covers the products and any discount shown at checkout; it does not include a delivery charge.',
            'fr' => 'Non. Les modalités et le montant de la livraison sont convenus avec vous après la commande. Le paiement en ligne couvre les produits et les réductions affichées au paiement ; il n’inclut pas les frais de livraison.',
        ],
        'returns' => [
            'en' => 'Contact us before sending an item back or assuming that a refund is available. We will review your order and confirm the applicable options with you.',
            'fr' => 'Contactez-nous avant de renvoyer un article ou de considérer qu’un remboursement est possible. Nous examinerons votre commande et vous confirmerons les options applicables.',
        ],
    ];

    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly FaqItemRepository $faqItems)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        foreach (self::PAGES as $key => $locales) {
            $page = $this->entityManager->getRepository(CmsPage::class)->findOneBy(['key' => $key]);
            if ($page !== null && !$this->isUntouchedDraft($page)) {
                $io->writeln(sprintf('Page "%s": kept, it is published or was edited.', $key));
                continue;
            }
            $page ??= new CmsPage($key);
            $translations = [];
            foreach ($locales as $locale => $content) {
                $translations[] = (new CmsPageTranslation($locale, $content['title'], implode("\n\n", $content['parts'])))
                    ->setSeoTitle($content['title'])
                    ->setSeoDescription($content['seoDescription']);
            }
            $page->replaceTranslations($translations);
            $page->publish();
            $this->entityManager->persist($page);
            $io->writeln(sprintf('Page "%s": published.', $key));
        }

        $answers = [];
        foreach (self::PREVIOUS_FAQ as $key => $locales) {
            foreach ($locales as $locale => $answer) {
                $answers[$locale][$answer] = self::FAQ[$key][$locale];
            }
        }
        $updated = 0;
        foreach ($this->faqItems->findAll() as $item) {
            foreach ($item->getTranslations() as $translation) {
                $answer = $answers[$translation->getLocale()][$translation->getAnswer()] ?? null;
                if ($answer === null) {
                    continue;
                }
                $translation->setAnswer($answer);
                ++$updated;
            }
        }
        $this->entityManager->flush();

        $io->success(sprintf('Shop policies up to date; %d FAQ answers changed.', $updated));

        return Command::SUCCESS;
    }

    private function isUntouchedDraft(CmsPage $page): bool
    {
        if ($page->isPublished()) {
            return false;
        }
        foreach ($page->getTranslations() as $translation) {
            $isDraft = array_filter(self::DRAFT_PREFIXES, static fn (string $prefix): bool => str_starts_with($translation->getBody(), $prefix));
            if ($isDraft === []) {
                return false;
            }
        }

        return true;
    }
}
