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
            'body' => "Blossom Treasure Cosmetics is an online shop based in Cotonou, Benin. It brings products from several categories together in one catalogue, which grows as the shop publishes new items.\n\nBrowse the categories to discover the products currently listed by the shop. Open a product page to see the information available for that specific item.\n\nPrices and availability can vary from one product to another. Check the product page for the current details before adding an item to your bag.",
            'seoTitle' => 'About Blossom Treasure Cosmetics',
            'seoDescription' => 'Discover Blossom Treasure Cosmetics, an online shop based in Cotonou, Benin, with products from several categories.',
        ],
        'fr' => [
            'title' => 'À propos de Blossom Treasure Cosmetics',
            'body' => "Blossom Treasure Cosmetics est une boutique en ligne basée à Cotonou, au Bénin. Elle rassemble des produits de plusieurs catégories dans un même catalogue, qui évolue au fil des articles publiés par la boutique.\n\nParcourez les catégories pour découvrir les produits actuellement proposés par la boutique. Ouvrez une fiche produit pour consulter les informations disponibles sur l’article concerné.\n\nLes prix et la disponibilité peuvent varier d’un produit à l’autre. Consultez la fiche correspondante pour connaître les informations à jour avant d’ajouter un article à votre panier.",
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
