(function () {
    'use strict';

    var box = document.querySelector('.keel-seo');
    if (!box) {
        return;
    }

    var title = document.getElementById('keel-seo-field-title');
    var desc = document.getElementById('keel-seo-field-desc');
    var previewTitle = box.querySelector('[data-mp-preview="title"]');
    var previewDesc = box.querySelector('[data-mp-preview="desc"]');

    function count(field) {
        var label = box.querySelector('[data-mp-count="' + field.id + '"]');
        var max = parseInt(label.getAttribute('data-max'), 10);
        var length = (field.value || field.placeholder || '').length;
        label.textContent = length + ' / ' + max;
        label.classList.toggle('is-long', length > max);
        label.classList.toggle('is-auto', !field.value);
    }

    function update() {
        previewTitle.textContent = title.value || previewTitle.getAttribute('data-fallback');
        previewDesc.textContent = desc.value || previewDesc.getAttribute('data-fallback');
        count(title);
        count(desc);
    }

    title.addEventListener('input', update);
    desc.addEventListener('input', update);
    update();
})();
