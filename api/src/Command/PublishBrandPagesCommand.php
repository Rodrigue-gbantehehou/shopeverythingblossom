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

#[AsCommand(name: 'app:content:publish-brand-pages', description: 'Publish the owner-provided About and Contact content in English and French.')]
final class PublishBrandPagesCommand extends Command
{
    private const PAGES = [
        'about' => [
            'en' => ['About Blossom Treasure Cosmetics', "Blossom Treasure Cosmetics is an online store selling skincare and beauty products. Based in Cotonou, Benin, we deliver in Benin and ship to Nigeria, Ghana, Togo, Côte d’Ivoire and other destinations.\n\nOrders are placed on shopeverythingblossom.com."],
            'fr' => ['À propos de Blossom Treasure Cosmetics', "Blossom Treasure Cosmetics est une boutique en ligne de produits de soin de la peau et de beauté. Basée à Cotonou, au Bénin, la boutique livre au Bénin et expédie vers le Nigeria, le Ghana, le Togo, la Côte d’Ivoire et d’autres destinations.\n\nLes commandes se passent sur shopeverythingblossom.com."],
        ],
        'contact' => [
            'en' => ['Contact Blossom Treasure Cosmetics', "WhatsApp: +229 01 51 31 39 44\nEmail: ebereemmanuel072@gmail.com\n\nOnline skincare products store based in Cotonou, Benin."],
            'fr' => ['Contacter Blossom Treasure Cosmetics', "WhatsApp : +229 01 51 31 39 44\nE-mail : ebereemmanuel072@gmail.com\n\nBoutique en ligne de produits de soin de la peau basée à Cotonou, au Bénin."],
        ],
    ];

    public function __construct(private readonly EntityManagerInterface $entityManager) { parent::__construct(); }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach (self::PAGES as $key => $locales) {
            $page = $this->entityManager->getRepository(CmsPage::class)->findOneBy(['key' => $key]) ?? new CmsPage($key);
            $existing = [];
            foreach ($page->getTranslations() as $translation) $existing[$translation->getLocale()] = $translation;
            foreach ($locales as $locale => [$title, $body]) {
                if (isset($existing[$locale])) {
                    $existing[$locale]->setTitle($title)->setBody($body);
                    unset($existing[$locale]);
                } else {
                    $page->addTranslation(new CmsPageTranslation($locale, $title, $body));
                }
            }
            foreach ($existing as $translation) $page->getTranslations()->removeElement($translation);
            $page->publish();
            $this->entityManager->persist($page);
        }
        $this->entityManager->flush();
        (new SymfonyStyle($input, $output))->success('Published the About and Contact CMS pages in English and French.');
        return Command::SUCCESS;
    }
}
