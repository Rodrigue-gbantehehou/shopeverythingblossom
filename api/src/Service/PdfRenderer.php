<?php

namespace App\Service;

use App\Entity\CmsPage;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/** Turns a template that extends pdf/base.html.twig into a PDF, in memory. Nothing is written to a public folder. */
final readonly class PdfRenderer
{
    private const MEMORY = 256 * 1024 * 1024;
    private const STORE_NAME = 'Blossom Treasure Cosmetics';

    public function __construct(
        private Environment $twig,
        private EntityManagerInterface $entityManager,
        #[Autowire('%kernel.project_dir%/templates/pdf')]
        private string $templateDir,
        #[Autowire('%kernel.cache_dir%/dompdf')]
        private string $cacheDir,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private string $frontendUrl,
    ) {
    }

    /** @param array<string, mixed> $context */
    public function render(string $template, string $locale, array $context): string
    {
        $locale = $locale === 'fr' ? 'fr' : 'en';
        if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0o770, true) && !is_dir($this->cacheDir)) throw new \RuntimeException('The PDF cache folder cannot be created.');
        $html = $this->twig->render($template, $context + [
            'locale' => $locale,
            'store_name' => self::STORE_NAME,
            'store_contact' => $this->contactLines($locale),
            'store_site' => (string) parse_url($this->frontendUrl, PHP_URL_HOST),
            // A transparent PNG needs GD; without it the store name replaces the logo.
            'logo' => extension_loaded('gd') ? $this->templateDir.'/assets/logo.png' : null,
        ]);

        // Reading the fonts takes close to 100 MB. Running out of memory cannot be caught, and the e-mail would never leave.
        if (($limit = ini_parse_quantity((string) ini_get('memory_limit'))) > 0 && $limit < self::MEMORY) @ini_set('memory_limit', (string) self::MEMORY);

        $options = (new Options())
            ->setIsRemoteEnabled(false)->setIsPhpEnabled(false)->setIsJavascriptEnabled(false)
            ->setAllowedProtocols(['file://'])->setChroot([$this->templateDir])
            ->setDefaultFont('DejaVu Sans')->setFontCache($this->cacheDir)->setTempDir($this->cacheDir);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 36, 'Page {PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 6, [0.42, 0.37, 0.38]);

        return (string) $pdf->output();
    }

    /**
     * The store contact details are those of the published Contact page: its first paragraph.
     *
     * @return list<string>
     */
    private function contactLines(string $locale): array
    {
        $page = $this->entityManager->getRepository(CmsPage::class)->findOneBy(['key' => 'contact', 'published' => true]);
        $bodies = [];
        foreach ($page?->getTranslations() ?? [] as $translation) $bodies[$translation->getLocale()] = $translation->getBody();
        $body = trim(str_replace("\r", '', strip_tags($bodies[$locale] ?? $bodies['en'] ?? '')));
        $lines = array_map(trim(...), explode("\n", explode("\n\n", $body)[0]));

        return array_slice(array_values(array_filter($lines, static fn (string $line): bool => $line !== '' && mb_strlen($line) <= 90)), 0, 4);
    }
}
