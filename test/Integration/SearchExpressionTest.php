<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use Jield\Search\Solr\Expression\BoostExpression;
use Jield\Search\Solr\Expression\CompositeExpression;
use Jield\Search\Solr\Expression\ExpressionBuilder;
use Jield\Search\Solr\Query\QueryString;
use PHPUnit\Framework\TestCase;
use Solarium\QueryType\Select\Query\Query;

final class SearchExpressionTest extends TestCase
{
    public function testEmptySearchesMatchAllDocumentsWithoutADefaultTextField(): void
    {
        $builder = new ExpressionBuilder();
        foreach ([null, '', '  ', '*', '*:*'] as $query) {
            self::assertSame('*:*', (string) $builder->advancedSearchQuery($query, ['title', 'title_sort']));
        }
    }

    public function testBoostedFieldsRemainQueryExpressions(): void
    {
        $builder = new ExpressionBuilder();
        self::assertSame(
            '(title:*software* OR title_sort:*software*^2)',
            (string) $builder->advancedSearchQuery('software', ['title', 'title_sort']),
        );
        self::assertSame('"a\\:b"^3', (string) new BoostExpression(3, 'a:b'));
    }

    public function testPhraseSearchesKeepFieldNamesAndBoosts(): void
    {
        $builder = new ExpressionBuilder();
        self::assertSame(
            'title:"smart city"^50',
            (string) $builder->advancedSearchQuery('"smart city"', ['title'], ['title' => 50]),
        );
    }

    public function testLegacyExpressionsBuildSolariumRequests(): void
    {
        $builder = new ExpressionBuilder();
        $query = new Query();
        $query->setQuery((string) $builder->advancedSearchQuery(
            searchQuery: 'solar wind',
            fields: ['title_sort', 'summary'],
            boostFields: ['title_sort' => 100],
        ));
        $query->addFilterQuery([
            'key' => 'visible_projects',
            'query' => $builder->comp(
                expr: [
                    $builder->field(field: 'published', expr: true),
                    $builder->field(field: 'project_id', expr: $builder->grp(expr: [12, 34])),
                ],
                type: CompositeExpression::TYPE_AND,
            ),
        ]);
        $query->addFilterQuery([
            'key' => 'tenant',
            'query' => new QueryString('tenant_id:<id>')->setPlaceholder('id', 42),
        ]);

        $request = $query->getRequestBuilder()->build($query);

        self::assertSame(
            '((title_sort:*solar* OR title_sort:*wind*)^100 OR (summary:*solar* OR summary:*wind*))',
            $request->getParam('q'),
        );
        self::assertSame(['published:"true" AND project_id:(12 34)', 'tenant_id:42'], $request->getParam('fq'));
    }

    public function testLegacyLiteralAcceptsScalarArguments(): void
    {
        $builder = new ExpressionBuilder();

        self::assertSame('meeting_id:42', (string) $builder->field('meeting_id', $builder->lit(expr: 42)));
        self::assertSame('active:1', (string) $builder->field('active', $builder->lit(expr: true)));
        self::assertSame('1.5', (string) $builder->lit(expr: 1.5));
        self::assertNull($builder->lit(expr: null));
    }
}
