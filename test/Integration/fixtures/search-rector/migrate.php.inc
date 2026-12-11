<?php

namespace Fixture;

use DateTime;
use Jield\Search\Service\AbstractSearchService;
use Jield\Search\Solr\Expression\CompositeExpression as Composite;
use Jield\Search\Solr\Expression\ExpressionBuilder as LegacyBuilder;

class ProjectSearch extends AbstractSearchService
{
    public function prepare(?string $text, array $ids, ?DateTime $after): void
    {
        $legacy = new LegacyBuilder();
        $search = $legacy->advancedSearchQuery(boostFields: ['title' => 4], fields: ['title', 'body_sort'], searchQuery: $text);
        $this->query->setQuery(query: (string) $search);
        $this->query->addFilterQuery([
            'query' => $legacy->comp(type: Composite::TYPE_AND, expr: [
                $legacy->field('active', true),
                $legacy->field('id', $legacy->grp($ids)),
            ]),
            'key' => 'visible',
        ]);

        if ($after instanceof DateTime) {
            $this->query->addFilterQuery(['key' => 'date', 'query' => $legacy->field('date', $legacy->dateRange(from: $after))]);
        }
    }

    public function publicSearch(?string $text): void
    {
        $this->prepare($text, [1], null);
        $legacy = new LegacyBuilder();
        $this->query->addFilterQuery(['key' => 'website', 'query' => $legacy->field('website', true)]);
    }

    public function find(): void
    {
        $legacy = new LegacyBuilder();
        $this->query->setQuery((string) $legacy->all());
        $this->getSolrClient()->execute($this->query);
    }

    public function export(): void
    {
        $legacy = new LegacyBuilder();
        $query = $this->getSolrClient()->createSelect();
        $query->setQuery((string) $legacy->all());
        $query->setRows(100);
        $this->getSolrClient()->execute($query);
    }
}
-----
<?php

namespace Fixture;

use DateTime;
use Jield\Search\Service\AbstractSearchService;
use Jield\Search\Solr\Expression\CompositeExpression as Composite;
use Jield\Search\Solr\Expression\ExpressionBuilder as LegacyBuilder;

class ProjectSearch extends AbstractSearchService
{
    public function prepare(?string $text, array $ids, ?DateTime $after): void
    {
        $query = $this->getSolrClient()->createSelect();
        $this->query = $query;
        $this->facetSet = $query->getFacetSet();
        $this->facets = [];
        $queryBuilder = new \Jield\Search\Solr\QueryBuilder($query);
        $expr = $queryBuilder->expr();
        $queryBuilder->search($text, ['title' => 4, 'body_sort' => 2], minimumMatch: 0);
        $queryBuilder->addFilter('visible', $expr->andX($expr->eq('active', true), $expr->in('id', $ids)));
        if ($after instanceof DateTime) {
            $queryBuilder->addFilter('date', $expr->range('date', $after, null));
        }
    }

    public function publicSearch(?string $text): void
    {
        $this->prepare($text, [1], null);
        $query = $this->getQuery();
        $queryBuilder = new \Jield\Search\Solr\QueryBuilder($query);
        $expr = $queryBuilder->expr();
        $queryBuilder->addFilter('website', $expr->eq('website', true));
    }

    public function find(): void
    {
        $query = $this->getSolrClient()->createSelect();
        $queryBuilder = new \Jield\Search\Solr\QueryBuilder($query);
        $queryBuilder->search(null);
        $this->getSolrClient()->execute($query);
    }

    public function export(): void
    {
        $query = $this->getSolrClient()->createSelect();
        $queryBuilder = new \Jield\Search\Solr\QueryBuilder($query);
        $queryBuilder->search(null);
        $query->setRows(100);
        $this->getSolrClient()->execute($query);
    }
}
