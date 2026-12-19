import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// Add readable, label-based placeholders where a text field has no explicit hint.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('input:not([type]), input[type="text"], input[type="email"], input[type="url"], input[type="search"], textarea').forEach((field) => {
        if (field.hasAttribute('placeholder') || field.readOnly || field.disabled) return;
        const label = (field.id ? document.querySelector(`label[for="${CSS.escape(field.id)}"]`) : null)
            || field.closest('label')
            || field.parentElement?.querySelector('label');
        let labelText = label?.textContent || field.name || 'value';
        labelText = labelText.replace(/[*:]/g, '').replace(/\s+/g, ' ').trim();
        if (labelText.length > 42) labelText = labelText.slice(0, 39).trimEnd() + '...';
        field.placeholder = field.tagName === 'TEXTAREA'
            ? `Enter ${labelText.toLowerCase()}...`
            : `Enter ${labelText.toLowerCase()}`;
    });
});
