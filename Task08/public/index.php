<?php

declare(strict_types=1);

require __DIR__ . '/../src/forms.php';

$title = 'Станция техобслуживания';
require __DIR__ . '/../templates/header.php';
?>
        <ul class="page-links">
            <li><a href="master_form.php">Добавить мастера</a></li>
            <li><a href="schedule_form.php">Составить график работы</a></li>
            <li><a href="appointment_form.php">Записаться к мастеру</a></li>
        </ul>
<?php require __DIR__ . '/../templates/footer.php'; ?>
