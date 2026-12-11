# Solr search queries

Use `Jield\Search\Solr\QueryBuilder` with a Solarium select query. Pass user
text to `search()` and build application filters with `expr()`. Execute the
result through the Solarium client or the framework's search service.

```php
use Jield\Search\Solr\QueryBuilder;

$builder = new QueryBuilder($client->createSelect());
$expr = $builder->expr();

$query = $builder
    ->search($searchText, ['title_txt' => 4, 'body_txt'])
    ->addFilter('tenant', $expr->eq('tenant_id', $tenantId))
    ->addFilter('visibility', $expr->andX(
        $expr->eq('published_b', true),
        $expr->in('status_s', ['Open', 'Pending']),
    ))
    ->getQuery();

$query->setRows(25);
$results = $client->select($query);
```

In a subclass of `AbstractSearchService`, call `$this->createQueryBuilder()` to
wrap the current select query. Each builder updates the query it wraps, so the
normal service, facets, and paginator can keep using that same instance.

## Search box syntax

| Input | Matching behavior |
| --- | --- |
| `solar wind` | Both words must match by default. They may match in different search fields. |
| `"smart city"` | The analyzed phrase must match in order within one field. |
| `+solar` or `+"smart city"` | The attached word or phrase is required, even when matching is relaxed. |
| `solar -archive` or `solar -"press release"` | Exclude documents matching the attached word or phrase. |
| `-archive` | Start with all documents and exclude matches for `archive`. Application filters still apply. |
| Blank input, `null`, `*`, or `*:*` | Browse all documents allowed by the filters. |

Use double quotes for phrases. An unclosed double quote runs to the end of the
input. Whitespace is normalized, and empty quotes and stand-alone signs are
skipped. Use `\"`, `\\`, `\+`, and `\-` to enter a literal quote,
backslash, plus, or minus. Signs inside words, such as in `C++` or `ice-blue`,
are literal. Other Solr syntax, including field names with colons, Boolean
keywords, and wildcards within a search, is escaped before parsing. Case,
punctuation, stop words, synonyms, and stemming depend on the schema's query
analyzers.

### Fields and matching

`search($text, $fields, $minimumMatch = 100)` accepts a list of schema field names,
an array of field-to-boost pairs, or a mix as shown above. Choose indexed text
fields from application configuration. Higher boosts increase the contribution
of matches in those fields. An empty field list uses the Solr request handler's
`qf` or the default field (`df`). You can set `df` with
`$query->setQueryDefaultField('body_txt')`.

Use `minimumMatch: 0` to make unmarked clauses optional. If there are no required
clauses, at least one positive clause must still match. For example,
`search('+solar wind', ['title_txt', 'body_txt'], minimumMatch: 0)` requires
`solar` and lets `wind` improve the score. Other percentages from 0 to 100 are
passed to Solr's minimum-match calculation.

`search()` selects eDisMax for the main query and supplies its options as local
parameters. Each call replaces the text and its settings. eDisMax uses the
schema's indexed terms and applies field boosts with `qf`. For prefix or
substring search, configure an indexed edge n-gram or n-gram field and include
it in the field list. [Apache Solr eDisMax reference](https://solr.apache.org/guide/solr/latest/query-guide/edismax-query-parser.html)

## Filters

Each named `addFilter()` becomes a Solr filter query (`fq`). Solr requires
every filter to match, evaluates them independently of scoring, and can cache
their results.
Use `orX()` for alternatives within a single filter. Adding an existing key
replaces its expression and retains the filter's local parameters. Call
`removeFilter($key)` to remove that filter.

| Expression | Use |
| --- | --- |
| `eq($field, $value)` | Match a string, number, boolean, or date. Use a keyword field for exact string equality. |
| `in($field, $values)` | Match any of the values. An empty array matches no documents. |
| `range($field, from: $min, to: $max)` | Match a numeric, date, or lexical range. A null bound makes that end open. |
| `exists($field)` | Require an indexed value for the field. |
| `andX($first, ...$rest)`, `orX($first, ...$rest)` | Group one or more expressions with an explicit Boolean operator. |
| `not($expression)` | Negate an expression, including inside an OR group. |
| `raw($expression)` | Use a complete Solr expression supplied by application code. Pass data values through the typed helpers. |

Date values implement `DateTimeInterface` and are rendered as UTC instants
with millisecond precision. Bounds are inclusive by default. Set
`includeFrom: false` or `includeTo: false` to exclude that endpoint. For a calendar
day, use local midnight and the next local midnight with `includeTo: false`,
which accounts for daylight saving changes.

Use Solarium for facet tags, cache settings, sorts, paging, and other request
options. For example, after adding a filter named `status`, call
`$query->getFilterQuery('status')?->addTag('status')` and use the corresponding
exclusion on the facet. Keep parser-specific raw filters with local parameters
as their own named filters. [Apache Solr filter query reference](https://solr.apache.org/guide/solr/latest/query-guide/common-query-parameters.html#fq-filter-query-parameter)

## Legacy API compatibility

Existing applications can continue using the deprecated
`Jield\Search\Solr\Expression\*` classes, `ExpressionInterface`,
`Query\QueryString`, and `Util` under their original namespaces. They keep
the legacy query rendering. Use `QueryBuilder` for new searches and migrate
existing services as you verify their results against your Solr schema.

## Migration instructions for coding agents

Use this section when migrating a consuming application from
`Jield\Search\Solr\Expression\*`, `Jield\Search\Solr\ExpressionInterface`,
`Jield\Search\Solr\Query\QueryString`, or `Jield\Search\Solr\Util`.

1. Locate legacy imports, fully qualified references, and helpers that return
   compiled strings to `setQuery()` or `setFilterQuery()` wrappers. Trace each
   result to the select query that executes it.
2. Move `searchQuery()` and `advancedSearchQuery()` calls to
   `(new QueryBuilder($query))->search($text, $fields)`, or use
   `$this->createQueryBuilder()` inside a search service. Fold `boostFields`
   into the `$fields` array. Prefer analyzed search fields and verify matches
   if the old fields depended on implicit substring wildcards or a `_sort`
   suffix boost. Use `minimumMatch: 0` if the caller needs the previous
   any-word behavior. Remove any duplicate DisMax or eDisMax component
   configuration that sets the main parser. The builder supplies that parser
   and its options when it sets `q`.
3. Move constraints into named `fq` filters. Preserve each caller's filter
   keys, facet tags, Boolean grouping, and date inclusivity. Keep tenant,
   permission, and visibility constraints on every path, including empty
   search and exclusion-only search. Preserve the current select query's
   facets, sorts, and pagination.
4. Use the mappings below for application expressions. Review callers that
   assembled Solr syntax dynamically. Convert their data arguments to typed
   filter values, use Solarium's own query options for advanced features, and
   reserve raw syntax for application-owned expressions.
5. Remove old imports and type declarations. Verify returned IDs and ordering
   for multi-field terms, quoted phrases, exclusions, blank searches, filter
   combinations, and the applicable permission and facet behavior against the
   application's Solr schema.

| Legacy pattern | Replacement |
| --- | --- |
| `field($field, eq($value))`, `field($field, $value)`, `number($field, $value)` | `$expr->eq($field, $value)`. For an old raw string operand, review whether it represented a value or Solr syntax. |
| `field($field, grp($values))`, `field($field, $values)` | `$expr->in($field, $values)` for any-of matching. For all-of matching, use `andX()` across individual values. Decide how the application handles an empty list. |
| `comp()`, `grp()`, `andX()`, `orX()` | `$expr->andX(...)` or `$expr->orX(...)` with explicit grouping. Check the old parser's default operator when it used spaces between clauses. |
| `field($field, range(...))`, `field($field, dateRange(...))`, `day()` | `$expr->range($field, from: ..., to: ...)`. Pass dates directly. Set exclusive endpoints explicitly for `btwnRange()` or half-open date ranges. |
| `field($field, '*')`, `not()`, `prhb()` | `$expr->exists($field)` if the wildcard meant existence. Negate a complete filter with `$expr->not(...)`. |
| `all()`, `all($expression)` | Use `search(null)` for a browse query. For an existing trusted main query, apply it directly with Solarium's `setQuery()`. |
| `wild()`, `boost()`, `phrase()` for user text | Use `search()` and its field boosts and phrase syntax. Review the schema if substring matching is required. |
| `tag()`, `excludeTag()`, `noCache()` | Use Solarium filter tags, facet exclusions, and `setCache(false)` on the filter query. |
| `lit()`, `localParams()`, `QueryString`, geographic or function expressions | Use native Solarium components or `$expr->raw(...)` for application-owned syntax. Use the typed expressions for values embedded by an old template. |

### Example service migration

```php
// Before
$eb = new \Jield\Search\Solr\Expression\ExpressionBuilder();
$this->getQuery()->setQuery((string) $eb->advancedSearchQuery(
    $searchText,
    ['title_txt', 'body_txt'],
    ['title_txt' => 4],
));
$this->getQuery()->createFilterQuery('tenant')
    ->setQuery((string) $eb->field('tenant_id', $tenantId));

// After
$builder = $this->createQueryBuilder();
$builder
    ->search($searchText, ['title_txt' => 4, 'body_txt'])
    ->addFilter('tenant', $builder->expr()->eq('tenant_id', $tenantId));
```
