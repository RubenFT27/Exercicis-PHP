<?php
echo "<strong>Hash para admin123 (lotus):</strong><br>";
echo password_hash('admin123', PASSWORD_DEFAULT) . "<br><br>";

echo "<strong>Hash para 12345678 (cefalon y babytenno):</strong><br>";
echo password_hash('12345678', PASSWORD_DEFAULT);
?>