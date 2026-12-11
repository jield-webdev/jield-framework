<?php

namespace Fixture;

use DateTime;
use Jield\Search\Service\AbstractSearchService;
use Jield\Search\Solr\Expression\ExpressionBuilder;

class SearchForReview extends AbstractSearchService
{
    public function raw(string $syntax): void
    {
        $eb = new ExpressionBuilder();
        $this->query->setQuery((string) $eb->all());
        $this->query->addFilterQuery(['key' => 'raw', 'query' => $eb->lit($syntax)]);
    }

    public function tagged(): void
    {
        $eb = new ExpressionBuilder();
        $this->query->addFilterQuery(['key' => 'visible', 'query' => $eb->field('active', true), 'tag' => 'facet']);
    }

    public function alternateTimezone(DateTime $from): void
    {
        $eb = new ExpressionBuilder();
        $this->query->addFilterQuery([
            'key' => 'after',
            'query' => $eb->field('date', $eb->dateRange(from: $from, timezone: 'Europe/Paris')),
        ]);
    }

    public function unmanaged(): void
    {
        $this->query->setQuery('*:*');
        $this->getSolrClient()->execute($this->query);
    }
}
