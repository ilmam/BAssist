# Lists and paging

A list table asks the server for one page at a time. There are two ways the server answers.

## 1. Page from the database (the normal case)

`BaseRepository::getPage($filters, $offset, $limit, $orderBy, $direction)` filters, counts, orders and
cuts the list in SQL. Only the rows of that page are loaded, get their relations and become view DTOs.

`Api\BaseApiController::index()` uses it when the request:

- asks for a page (`length` is set),
- has no search text (global or per column),
- is ordered by one stored column, or not ordered.

Which fields count as a stored column is decided by `BaseRepository::sortableColumn($field)`: a column of
the model's own table. `code` (BN-3) orders by its `number`.

## 2. In memory (search and computed columns)

Searching looks at what the user sees: codes like `FR-3`, relation labels like `project.name`, values
built in a DTO. Those do not exist as columns, so the server still loads every row of the list
(`getAll()`), and the datatable package searches, orders and cuts it in PHP. The same happens when the
list is ordered by a computed field.

Both paths return the same JSON shape. `tests/Feature/ListPagingTest.php` covers both.

## For a repository with its own row mapping

Override `toViewCollection()` (not `getAll()`), so both paths use the same mapping. `RiskRepository` is
the example.

## MCP list

`EntityRecordService::list()` uses `getPage()` when there is no search text. `total` is then the count
in the database, and deprecated records are left out in SQL. With a search text it reads every row, as
before.

## Known limits

- Ordering in SQL follows the database's collation. Ordering in memory follows PHP. Mixed-case or
  accented text can come out in a slightly different order between the two paths.
- A list that is searched is still loaded in full. If a list grows to many thousands of rows, the next
  step is to search stored columns in SQL as well.
