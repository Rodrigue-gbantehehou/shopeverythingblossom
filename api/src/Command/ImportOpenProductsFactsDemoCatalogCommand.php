<?php

namespace App\Command;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Entity\ProductImageTranslation;
use App\Entity\ProductTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(
    name: 'app:catalog:import-open-products-facts-demo',
    description: 'Importe des fiches de démonstration ouvertes, sans prix ni stock.',
)]
final class ImportOpenProductsFactsDemoCatalogCommand extends Command
{
    private const MANIFEST_PATH = '/public/open-data/open-products-facts-demo-catalog.json';
    private const DATA_LICENSE_URL = 'https://opendatacommons.org/licenses/odbl/1-0/';
    private const IMAGE_LICENSE = 'CC BY-SA';
    private const IMAGE_LICENSE_URL = 'https://openfoodfacts.github.io/openfoodfacts-server/api/tutorials/license-be-on-the-legal-side/';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = $this->projectDir . self::MANIFEST_PATH;
        if (!is_file($path)) {
            $io->error(sprintf('Manifeste introuvable : %s', $path));
            return Command::FAILURE;
        }

        try {
            $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $io->error(sprintf('Manifeste JSON invalide : %s', $exception->getMessage()));
            return Command::FAILURE;
        }

        if (!is_array($manifest) || !isset($manifest['products']) || !is_array($manifest['products'])) {
            $io->error('Le manifeste ne contient pas de liste de produits valide.');
            return Command::FAILURE;
        }

        $categories = [];
        foreach (['skincare', 'makeup', 'clothing', 'home-and-kitchen', 'electronics-and-accessories', 'shoes', 'bags-and-accessories', 'baby-and-kids'] as $slug) {
            $category = $this->entityManager->getRepository(Category::class)->findOneBy(['slug' => $slug, 'active' => true]);
            if ($category instanceof Category) {
                $categories[$slug] = $category;
            }
        }

        $repository = $this->entityManager->getRepository(Product::class);
        $imported = 0;
        $skipped = 0;
        foreach ($manifest['products'] as $entry) {
            if (!$this->isValid($entry, $categories)) {
                ++$skipped;
                continue;
            }

            if ($repository->findOneBy(['barcode' => $entry['barcode']]) !== null) {
                ++$skipped;
                continue;
            }

            $name = trim($entry['name']);
            $barcode = $entry['barcode'];
            $product = (new Product($this->slugify($name) . '-' . $barcode))
                ->setBrand($entry['brand'] !== '' ? $entry['brand'] : null)
                ->setBarcode($barcode)
                ->setPackageQuantity($entry['quantity'] !== '' ? $entry['quantity'] : null)
                ->setDataSourceName('DEMO: Open Products Facts')
                ->setDataSourceUrl('https://world.openproductsfacts.org/product/' . rawurlencode($barcode))
                ->setDataLicense('ODbL 1.0')
                ->setDataLicenseUrl(self::DATA_LICENSE_URL)
                ->addCategory($categories[$entry['category']]);

            foreach (['en', 'fr'] as $locale) {
                $description = $locale === 'fr'
                    ? 'Fiche de démonstration issue d’Open Products Facts. Prix et disponibilité à confirmer par la boutique avant toute commande.'
                    : 'Demonstration listing from Open Products Facts. The shop must confirm price and availability before any order.';
                $product->addTranslation((new ProductTranslation($locale, $name))->setDescription($description));
            }

            $image = (new ProductImage($entry['image'], 0, true))
                ->setSourceAttribution('Open Products Facts contributors')
                ->setSourceUrl('https://world.openproductsfacts.org/product/' . rawurlencode($barcode))
                ->setLicense(self::IMAGE_LICENSE)
                ->setLicenseUrl(self::IMAGE_LICENSE_URL);
            foreach (['en', 'fr'] as $locale) {
                $image->addTranslation(new ProductImageTranslation($locale, $name));
            }
            $product->addImage($image);
            $this->entityManager->persist($product);
            ++$imported;
        }

        $this->entityManager->flush();
        $io->success(sprintf('%d fiches de démonstration importées, %d ignorées. Aucun prix, variante ou stock n’a été créé.', $imported, $skipped));
        return Command::SUCCESS;
    }

    /** @param mixed $entry @param array<string, Category> $categories */
    private function isValid(mixed $entry, array $categories): bool
    {
        if (!is_array($entry)) {
            return false;
        }
        foreach (['barcode', 'name', 'category', 'image'] as $field) {
            if (!isset($entry[$field]) || !is_string($entry[$field]) || trim($entry[$field]) === '') {
                return false;
            }
        }
        foreach (['brand', 'quantity'] as $field) {
            if (!isset($entry[$field]) || !is_string($entry[$field])) {
                return false;
            }
        }
        return preg_match('/^[0-9]{8,18}$/', $entry['barcode']) === 1
            && isset($categories[$entry['category']])
            && filter_var($entry['image'], FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($entry['image'], PHP_URL_SCHEME), ['http', 'https'], true)
            && str_starts_with((string) parse_url($entry['image'], PHP_URL_HOST), 'images.openproductsfacts.org')
            && strlen($entry['name']) <= 180
            && strlen($entry['brand']) <= 180
            && strlen($entry['quantity']) <= 80;
    }

    private function slugify(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        return trim(strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $ascii)), '-');
    }
}
