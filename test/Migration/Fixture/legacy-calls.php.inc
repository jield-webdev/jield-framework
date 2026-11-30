<?php

declare(strict_types=1);

namespace Application;

use Doctrine\ORM\EntityManagerInterface;
use Jield\Twig\View\TwigRenderer;
use Laminas\Paginator\Paginator as PageList;
use Laminas\View\Model\ModelInterface;
use ZfcTwig\View\TwigRenderer as LegacyTwigRenderer;

function ceil(float $value): int
{
    return 1;
}

final class ReportRenderer extends TwigRenderer
{
    public function render(string|ModelInterface $nameOrModel, $values = null): string
    {
        return parent::render($nameOrModel, $values);
    }

    public static function format(array $variables): string
    {
        return '';
    }
}

function migrate(
    EntityManagerInterface $entityManager,
    object $entity,
    ?TwigRenderer $twigRenderer,
    LegacyTwigRenderer $legacyRenderer,
    ReportRenderer $reportRenderer,
    PageList $paginator,
    object $other,
    int $page,
): void {
    if (!$entityManager->contains(entity: $entity)) {
        $entityManager->persist(entity: $entity);
    }
    $entityManager->contains(object: $entity);
    $twigRenderer?->render(values: ['news' => $entity], nameOrModel: 'extensions/news/list');
    $legacyRenderer->render('extensions/news/list', values: ['news' => $entity]);
    $legacyRenderer->render(...['nameOrModel' => 'extensions/news/list']);
    $reportRenderer->render(nameOrModel: 'extensions/reports/list');
    ReportRenderer::format(values: ['news' => $entity]);
    $other->render(nameOrModel: 'extensions/news/list', values: []);

    $paginator::setDefaultItemCountPerPage(count: 25);
    $paginator::setDefaultItemCountPerPage(10);
    $paginator->setCurrentPageNumber(pageNumber: $page);
    $paginator->setPageRange(
        pageRange: \ceil(num: $paginator->getTotalItemCount() / $paginator::getDefaultItemCountPerPage())
    );
    $paginator->setPageRange(ceil(5.3));
    $paginator->setPageRange((int) \ceil(5.3));
    PageList::setDefaultItemCountPerPage(25);
    $saved = $paginator::setDefaultItemCountPerPage(25);
    $getter = $paginator::getDefaultItemCountPerPage(...);
    $other::setDefaultItemCountPerPage(count: 25);
}
-----
<?php

declare(strict_types=1);

namespace Application;

use Doctrine\ORM\EntityManagerInterface;
use Jield\Twig\View\TwigRenderer;
use Laminas\Paginator\Paginator as PageList;
use Laminas\View\Model\ModelInterface;
use ZfcTwig\View\TwigRenderer as LegacyTwigRenderer;

function ceil(float $value): int
{
    return 1;
}

final class ReportRenderer extends TwigRenderer
{
    public function render(string|ModelInterface $nameOrModel, $values = null): string
    {
        return parent::render($nameOrModel, $values);
    }

    public static function format(array $variables): string
    {
        return '';
    }
}

function migrate(
    EntityManagerInterface $entityManager,
    object $entity,
    ?TwigRenderer $twigRenderer,
    LegacyTwigRenderer $legacyRenderer,
    ReportRenderer $reportRenderer,
    PageList $paginator,
    object $other,
    int $page,
): void {
    if (!$entityManager->contains(object: $entity)) {
        $entityManager->persist(object: $entity);
    }
    $entityManager->contains(object: $entity);
    $twigRenderer?->render(variables: ['news' => $entity], templateNameOrModel: 'extensions/news/list');
    $legacyRenderer->render('extensions/news/list', variables: ['news' => $entity]);
    $legacyRenderer->render(...['nameOrModel' => 'extensions/news/list']);
    $reportRenderer->render(nameOrModel: 'extensions/reports/list');
    ReportRenderer::format(variables: ['news' => $entity]);
    $other->render(nameOrModel: 'extensions/news/list', values: []);

    $paginator->setItemCountPerPage(itemCountPerPage: 25);
    $paginator->setItemCountPerPage(10);
    $paginator->setCurrentPageNumber(pageNumber: $page);
    $paginator->setPageRange(
        pageRange: (int) \ceil(num: $paginator->getTotalItemCount() / $paginator->getItemCountPerPage())
    );
    $paginator->setPageRange(ceil(5.3));
    $paginator->setPageRange((int) \ceil(5.3));
    PageList::setDefaultItemCountPerPage(25);
    $saved = $paginator::setDefaultItemCountPerPage(25);
    $getter = $paginator::getDefaultItemCountPerPage(...);
    $other::setDefaultItemCountPerPage(count: 25);
}
