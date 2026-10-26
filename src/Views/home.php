<?php
/** @var bool $databaseOk */
?>
<h1>Hello OndeVai</h1>
<p>Bring along groceries for a neighbour when you are going to Continente anyway.</p>

<?php if ($databaseOk): ?>
    <p class="status status--ok" role="status">Database connection: OK</p>
<?php else: ?>
    <p class="status status--error" role="status">Database connection: not available</p>
<?php endif; ?>
