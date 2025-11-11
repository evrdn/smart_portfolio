document.addEventListener('DOMContentLoaded', function () {
    const select = document.getElementById('currency-select');
    const button = document.getElementById('submit-button');

    if (select && button) {
        // Désactive le bouton si aucune valeur sélectionnée (prompt = '')
        button.disabled = !select.value;

        // Réactive uniquement si un choix réel est fait
        select.addEventListener('change', function () {
            button.disabled = !this.value;
        });
    }
});
