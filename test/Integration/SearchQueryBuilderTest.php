<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use DateTime;
use DateTimeImmutable;
use InvalidArgumentException;
use Jield\Search\Solr\FilterExpressionBuilder;
use Jield\Search\Solr\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Solarium\QueryType\Select\Query\Query;

final class SearchQueryBuilderTest extends TestCase
{
    private const string EDISMAX = '{!edismax uf=-* q.op=OR sow=false lowercaseOperators=false qs=0 mm=100%}';

    #[DataProvider('searches')]
    public function testSearchTextRendersAsSolrRequest(?string $text, string $expected): void
    {
        $query = new QueryBuilder(new Query())->search($text)->getQuery();
        $request = $query->getRequestBuilder()->build($query);

        self::assertSame($expected === '*:*' ? $expected : self::EDISMAX . $expected, $request->getParam('q'));
        self::assertSame('lucene', $request->getParam('defType'));
    }

    /** @return iterable<string, array{?string, string}> */
    public static function searches(): iterable
    {
        yield 'null' => [null, '*:*'];
        yield 'unicode whitespace' => [" \t\u{00A0}\u{3000}", '*:*'];
        yield 'wildcard shorthand' => ['*', '*:*'];
        yield 'match all' => ['*:*', '*:*'];
        yield 'empty phrase and detached signs' => [' + "" - ', '*:*'];
        yield 'terms and phrases' => [
            'café +"smart city" +policy -archive -"press release"',
            'café +"smart city" +policy -archive -"press release"',
        ];
        yield 'boolean words within a phrase' => ['"research OR development" grant', '"research OR development" grant'];
        yield 'only exclusions' => ['-archive -"press release"', '*:* -archive -"press release"'];
        yield 'unclosed quote' => ["energy -\"old\tpolicy", 'energy -"old policy"'];
        yield 'adjacent clauses' => ['one"two three"four', 'one "two three" four'];
        yield 'escaped literals' => ['"he said \"hello\"" \-name C:\temp', '"he said \"hello\"" \-name C\:\\\\temp'];
        yield 'punctuation inside terms' => ['C++ ice-blue /a.*/ foo?bar', 'C\+\+ ice\-blue \/a.\*\/ foo\?bar'];
        yield 'mixed wildcards are literal' => ['star *:*', 'star \*\:\*'];
        yield 'boolean words' => ['AND OR NOT TO and or', '"AND" "OR" "NOT" "TO" and or'];
        yield 'field and local parameter syntax' => ['_query_:{!term f=id}x^50', '_query_\:\{\!term f=id\}x\^50'];
    }

    public function testBoostsAndMinimumMatchAreScopedToTextAndClearedByTheNextSearch(): void
    {
        $select = new Query();
        $select->setQueryDefaultField('summary');
        $select->setQueryDefaultOperator(Query::QUERY_OPERATOR_AND);
        $select->setRows(25);
        $builder = new QueryBuilder($select);
        $builder->addFilter('visible', $builder->expr()->eq('visible_b', true));

        $query = $builder->search('+solar wind', ['title' => 4, 'summary'], minimumMatch: 0)->getQuery();
        $request = $query->getRequestBuilder()->build($query);

        self::assertSame($select, $query);
        self::assertSame(
            "{!edismax uf=-* q.op=OR sow=false lowercaseOperators=false qs=0 mm=0% qf='title^4 summary'}+solar wind",
            $request->getParam('q'),
        );
        self::assertSame('AND', $request->getParam('q.op'));
        self::assertSame('summary', $request->getParam('df'));
        self::assertSame(25, $request->getParam('rows'));
        self::assertSame('visible_b:true', $request->getParam('fq'));

        $builder->search(null);
        self::assertSame('*:*', $query->getQuery());
        $builder->search('wind');
        self::assertSame(self::EDISMAX . 'wind', $query->getQuery());
        self::assertSame('visible_b:true', $query->getFilterQuery('visible')?->getQuery());
    }

    public function testFilterCompositionAndNamedReplacement(): void
    {
        $query = new Query();
        $query->createFilterQuery('tenant')->setQuery('tenant_id:23');
        $builder = new QueryBuilder($query);
        $expr = $builder->expr();

        $builder->addFilter('visibility', $expr->andX(
            $expr->eq('published_b', true),
            $expr->orX($expr->in('status', ['Open', 'Pending']), $expr->not($expr->exists('status'))),
        ));
        $request = $query->getRequestBuilder()->build($query);
        self::assertSame([
            'tenant_id:23',
            '(published_b:true AND (status:("Open" OR "Pending") OR (*:* AND NOT (status:*))))',
        ], $request->getParam('fq'));

        $query->getFilterQuery('visibility')?->addTag('visibility');
        $builder->addFilter('visibility', $expr->eq('published_b', false));
        $request = $query->getRequestBuilder()->build($query);
        self::assertSame(['tenant_id:23', '{!tag=visibility}published_b:false'], $request->getParam('fq'));

        $builder->removeFilter('visibility');
        $request = $query->getRequestBuilder()->build($query);
        self::assertSame('tenant_id:23', $request->getParam('fq'));
    }

    public function testFilterValuesAndRanges(): void
    {
        $expr = new FilterExpressionBuilder();
        $from = new DateTime('2026-01-01T00:00:00.123+01:00');
        $to = new DateTimeImmutable('2026-02-01T00:00:00+01:00');

        self::assertSame('published:["2025-12-31T23:00:00.123Z" TO "2026-01-31T23:00:00.000Z"}', (string) $expr->range(
            'published',
            $from,
            $to,
            includeTo: false,
        ));
        self::assertSame('+01:00', $from->format('P'));
        self::assertSame('price:[* TO 12.5]', (string) $expr->range('price', to: 12.5));
        self::assertSame('price:{\-3 TO *]', (string) $expr->range('price', from: -3, includeFrom: false));
        self::assertSame('status:["*" TO "Z"]', (string) $expr->range('status', '*', 'Z'));
        self::assertSame('code:"x\" OR *:*"', (string) $expr->eq('code', 'x" OR *:*'));
        self::assertSame('(*:* AND NOT *:*)', (string) $expr->in('id', []));
        self::assertSame('id:(0 OR \-2)', (string) $expr->in('id', [0, -2]));
    }

    public function testRejectsInvalidSearchFieldsWithoutChangingTheQuery(): void
    {
        $builder = new QueryBuilder(new Query());
        $builder->search('first', ['title']);
        $previous = $builder->getQuery()->getQuery();

        try {
            $builder->search('second', ['title}*:*']);
            self::fail('Expected an invalid field name.');
        } catch (InvalidArgumentException) {
            self::assertSame($previous, $builder->getQuery()->getQuery());
        }
    }

    public function testRejectsInvalidSearchBoost(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new QueryBuilder(new Query())->search('solar', ['title' => INF]);
    }

    public function testRejectsInvalidUtf8(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new QueryBuilder(new Query())->search("\xff");
    }
}
