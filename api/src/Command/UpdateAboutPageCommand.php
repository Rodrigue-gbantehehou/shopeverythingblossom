<?php

namespace App\Command;

use App\Entity\CmsPage;
use App\Entity\CmsPageTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:content:update-about', description: 'Publish the factual About page in English and French.')]
final class UpdateAboutPageCommand extends Command
{
    /** @var array<string, array{title: string, body: string, seoTitle: string, seoDescription: string}> */
    private const CONTENT = [
        'en' => [
            'title' => 'About Blossom Treasure Cosmetics',
            'body' => "Blossom Treasure Cosmetics is an online shop based in Cotonou, Benin. It brings products from several categories together in one catalogue, which grows as the shop publishes new items.\n\nBrowse the categories and open a product page to see the information available for that item, including its current price and availability. Product details vary, so the product page is the best place to check the information for a specific item.\n\nHave a question before ordering or about an order? Contact us on WhatsApp at +229 01 51 31 39 44 or by email at ebereemmanuel072@gmail.com. If your message concerns an order, include its reference so we can identify it.",
            'seoTitle' => 'About Blossom Treasure Cosmetics',
            'seoDescription' => 'Discover Blossom Treasure Cosmetics, an online shop based in Cotonou, Benin, with products from several categories.',
        ],
        'fr' => [
            'title' => 'À propos de Blossom Treasure Cosmetics',
            'body' => "Blossom Treasure Cosmetics est une boutique en ligne basée à Cotonou, au Bénin. Elle rassemble des produits de plusieurs catégories dans un même catalogue, qui évolue au fil des articles publiés par la boutique.\n\nParcourez les catégories et ouvrez une fiche produit pour consulter les informations disponibles sur l’article, notamment son prix actuel et sa disponibilité. Les détails varient selon les produits ; la fiche correspondante est la référence pour un article précis.\n\nVous avez une question avant de commander ou au sujet d’une commande ? Contactez-nous sur WhatsApp au +229 01 51 31 39 44 ou par e-mail à ebereemmanuel072@gmail.com. Pour une demande liée à une commande, indiquez sa référence afin que nous puissions l’identifier.",
            'seoTitle' => 'À propos de Blossom Treasure Cosmetics',
            'seoDescription' => 'Découvrez Blossom Treasure Cosmetics, une boutique en ligne basée à Cotonou, au Bénin, avec des produits de plusieurs catégories.',
        ],
    ];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $repository = $this->entityManager->getRepository(CmsPage::class);
        $page = $repository->findOneBy(['key' => 'about']) ?? new CmsPage('about');
        $existing = [];
        foreach ($page->getTranslations() as $translation) {
            $existing[$translation->getLocale()] = $translation;
        }

        foreach (self::CONTENT as $locale => $content) {
            $translation = $existing[$locale] ?? new CmsPageTranslation($locale, $content['title'], $content['body']);
            $translation
                ->setTitle($content['title'])
                ->setBody($content['body'])
                ->setSeoTitle($content['seoTitle'])
                ->setSeoDescription($content['seoDescription']);
            $page->addTranslation($translation);
        }

        $page->publish();
        $this->entityManager->persist($page);
        $this->entityManager->flush();

        (new SymfonyStyle($input, $output))->success('Published the expanded About page in English and French.');
        return Command::SUCCESS;
    }
}
