<?php

namespace App\Command;

use App\Entity\Category;
use App\Entity\CategoryTranslation;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:catalog:ensure-categories',
    description: 'Crée les catégories initiales et organise les catégories beauté existantes.',
    aliases: ['app:catalog:ensure-departments'],
)]
final class EnsureStoreDepartmentsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryRepository $categories,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Enregistre les changements en base. Sans cette option, affiche seulement les opérations prévues.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $apply = (bool) $input->getOption('apply');
        $created = [];
        $changed = [];

        $categories = [
            'beauty' => $this->ensureCategory('beauty', 'Beauty', 'Beauté', $created),
            'clothing' => $this->ensureCategory('clothing', 'Clothing', 'Vêtements', $created),
            'home-and-kitchen' => $this->ensureCategory('home-and-kitchen', 'Home & Kitchen', 'Maison et cuisine', $created),
            'electronics-and-accessories' => $this->ensureCategory('electronics-and-accessories', 'Electronics & Accessories', 'Électronique et accessoires', $created),
            'shoes' => $this->ensureCategory('shoes', 'Shoes', 'Chaussures', $created),
            'bags-and-accessories' => $this->ensureCategory('bags-and-accessories', 'Bags & Accessories', 'Sacs et accessoires', $created),
            'baby-and-kids' => $this->ensureCategory('baby-and-kids', 'Baby & Kids', 'Bébé et enfants', $created),
        ];
        $icons = [
            'beauty' => 'beauty',
            'clothing' => 'fashion',
            'home-and-kitchen' => 'home',
            'electronics-and-accessories' => 'electronics',
            'shoes' => 'shoes',
            'bags-and-accessories' => 'bag',
            'baby-and-kids' => 'baby',
            'skincare' => 'skincare',
            'makeup' => 'makeup',
        ];
        $beauty = $categories['beauty'];

        foreach ($categories as $slug => $category) {
            if ($category->getParent() !== null) {
                $io->error(sprintf('La catégorie %s existe déjà comme sous-catégorie. Aucun changement n’a été enregistré ; corrigez sa hiérarchie dans l’administration.', $slug));
                return Command::FAILURE;
            }
            if ($category->getIcon() === null) {
                $category->setIcon($icons[$slug]);
                $changed[] = sprintf('Icône : %s → %s', $slug, $icons[$slug]);
            }
        }

        foreach (['skincare', 'makeup'] as $slug) {
            $category = $this->categories->findBySlug($slug);
            if ($category === null) {
                $io->warning(sprintf('La sous-catégorie %s est absente ; elle sera ignorée.', $slug));
                continue;
            }

            if ($category->getIcon() === null) {
                $category->setIcon($icons[$slug]);
                $changed[] = sprintf('Icône : %s → %s', $slug, $icons[$slug]);
            }

            if ($category->getParent() === null) {
                $category->setParent($beauty);
                $changed[] = sprintf('%s → beauty', $slug);
            } elseif ($category->getParent()->getId() !== $beauty->getId()) {
                $io->warning(sprintf('La sous-catégorie %s a déjà un autre parent ; ce rattachement est conservé.', $slug));
            }
        }

        foreach ($created as $category) {
            $io->writeln(sprintf('Créer la catégorie : %s', $category->getSlug()));
        }
        foreach ($changed as $relationship) {
            $io->writeln(sprintf('Modifier : %s', $relationship));
        }

        if (!$apply) {
            $io->note('Mode aperçu : aucune écriture en base. Relancez avec --apply pour enregistrer.');
            return Command::SUCCESS;
        }

        foreach ($created as $category) {
            $this->entityManager->persist($category);
        }
        $this->entityManager->flush();

        $io->success(sprintf('%d catégorie(s) créée(s), %d rattachement(s) effectué(s).', count($created), count($changed)));
        return Command::SUCCESS;
    }

    /** @param list<Category> $created */
    private function ensureCategory(string $slug, string $englishName, string $frenchName, array &$created): Category
    {
        $existing = $this->categories->findBySlug($slug);
        if ($existing !== null) {
            return $existing;
        }

        $category = new Category($slug);
        $category
            ->addTranslation(new CategoryTranslation('en', $englishName))
            ->addTranslation(new CategoryTranslation('fr', $frenchName));
        $created[] = $category;

        return $category;
    }
}
