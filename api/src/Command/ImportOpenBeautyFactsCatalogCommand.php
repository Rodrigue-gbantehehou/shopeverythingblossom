<?php

namespace App\Command;

use App\Entity\Category;
use App\Entity\CategoryTranslation;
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
    name: 'app:catalog:import-open-beauty-facts',
    description: 'Importe le catalogue cosmétique documenté depuis Open Beauty Facts.',
)]
final class ImportOpenBeautyFactsCatalogCommand extends Command
{
    private const MANIFEST_PATH = '/public/open-data/open-beauty-facts-catalog.json';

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
        $manifestPath = $this->projectDir . self::MANIFEST_PATH;
        if (!is_file($manifestPath)) {
            $io->error(sprintf('Catalogue source introuvable : %s', $manifestPath));
            return Command::FAILURE;
        }

        try {
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $io->error(sprintf('Le catalogue source est invalide : %s', $exception->getMessage()));
            return Command::FAILURE;
        }

        if (!isset($manifest['source'], $manifest['categories'], $manifest['products']) || !is_array($manifest['source']) || !is_array($manifest['categories']) || !is_array($manifest['products'])) {
            $io->error('Le catalogue source ne respecte pas le format attendu.');
            return Command::FAILURE;
        }

        $source = $manifest['source'];
        $categories = $this->importCategories($manifest['categories']);
        $imported = 0;
        $skipped = 0;

        foreach ($manifest['products'] as $entry) {
            if (!$this->isValidProduct($entry, $categories)) {
                $io->warning(sprintf('Produit ignoré : entrée invalide (%s).', is_array($entry) ? (string) ($entry['barcode'] ?? 'sans code-barres') : 'format incorrect'));
                ++$skipped;
                continue;
            }

            $barcode = $entry['barcode'];
            $products = $this->entityManager->getRepository(Product::class);
            if ($products->findOneBy(['barcode' => $barcode]) !== null) {
                ++$skipped;
                continue;
            }

            $slug = $this->slugify($entry['nameEn']) . '-' . $barcode;
            if ($products->findOneBy(['slug' => $slug]) !== null) {
                $io->warning(sprintf('Produit ignoré : le slug %s est déjà utilisé.', $slug));
                ++$skipped;
                continue;
            }

            $product = new Product($slug);
            $product
                ->setBrand($entry['brand'])
                ->setBarcode($barcode)
                ->setPackageQuantity($entry['quantity'])
                ->setDataSourceName((string) ($source['name'] ?? 'Open Beauty Facts'))
                ->setDataSourceUrl(sprintf('https://world.openbeautyfacts.org/product/%s', $barcode))
                ->setDataLicense((string) ($source['dataLicense'] ?? 'ODbL 1.0'))
                ->setDataLicenseUrl((string) ($source['dataLicenseUrl'] ?? 'https://opendatacommons.org/licenses/odbl/1-0/'))
                ->addCategory($categories[$entry['category']]);

            foreach (['en' => $entry['nameEn'], 'fr' => $entry['nameFr']] as $locale => $name) {
                $description = $locale === 'fr'
                    ? sprintf('Marque : %s. Contenance : %s. Code-barres GTIN : %s.', $entry['brand'], $entry['quantity'], $barcode)
                    : sprintf('Brand: %s. Pack size: %s. GTIN barcode: %s.', $entry['brand'], $entry['quantity'], $barcode);
                $product->addTranslation((new ProductTranslation($locale, $name))->setDescription($description));
            }

            $image = (new ProductImage($entry['image'], 0, true))
                ->setSourceAttribution((string) ($source['imageAttribution'] ?? 'Open Beauty Facts contributors'))
                ->setSourceUrl(sprintf('https://world.openbeautyfacts.org/product/%s', $barcode))
                ->setLicense((string) ($source['imageLicense'] ?? 'CC BY-SA 3.0'))
                ->setLicenseUrl((string) ($source['imageLicenseUrl'] ?? 'https://creativecommons.org/licenses/by-sa/3.0/'));
            $product->addImage($image);

            foreach (['en' => $entry['nameEn'], 'fr' => $entry['nameFr']] as $locale => $altText) {
                $image->addTranslation(new ProductImageTranslation($locale, $altText));
            }

            $this->entityManager->persist($product);
            ++$imported;
        }

        $this->entityManager->flush();
        $io->success(sprintf('%d produits importés, %d ignorés. Aucun prix, SKU vendeur ni stock n’a été inventé.', $imported, $skipped));

        return Command::SUCCESS;
    }

    /** @param list<array<string, mixed>> $entries @return array<string, Category> */
    private function importCategories(array $entries): array
    {
        $categoryRepository = $this->entityManager->getRepository(Category::class);
        $categories = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !isset($entry['slug'], $entry['nameEn'], $entry['nameFr'])) {
                continue;
            }

            $category = $categoryRepository->findOneBy(['slug' => $entry['slug']]);
            if (!$category instanceof Category) {
                $category = new Category($entry['slug']);
                $category->addTranslation(new CategoryTranslation('en', $entry['nameEn']));
                $category->addTranslation(new CategoryTranslation('fr', $entry['nameFr']));
                $this->entityManager->persist($category);
            }
            $categories[$entry['slug']] = $category;
        }

        return $categories;
    }

    /** @param mixed $entry @param array<string, Category> $categories */
    private function isValidProduct(mixed $entry, array $categories): bool
    {
        if (!is_array($entry)) {
            return false;
        }
        foreach (['barcode', 'brand', 'quantity', 'nameEn', 'nameFr', 'category', 'image'] as $key) {
            if (!isset($entry[$key]) || !is_string($entry[$key]) || trim($entry[$key]) === '') {
                return false;
            }
        }

        return preg_match('/^[0-9]{8,14}$/', $entry['barcode']) === 1
            && isset($categories[$entry['category']])
            && filter_var($entry['image'], FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($entry['image'], PHP_URL_SCHEME), ['http', 'https'], true)
            && strlen($entry['nameEn']) <= 180
            && strlen($entry['nameFr']) <= 180
            && strlen($entry['brand']) <= 180
            && strlen($entry['quantity']) <= 80;
    }

    private function slugify(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', $ascii));
        return trim($slug, '-');
    }
}
