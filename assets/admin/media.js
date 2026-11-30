(function () {
    'use strict';

    if (!window.wp || !wp.media) {
        return;
    }

    document.addEventListener('click', function (e) {
        var choose = e.target.closest('[data-mp-media-choose]');
        var remove = e.target.closest('[data-mp-media-remove]');
        var box = (choose || remove) ? (choose || remove).closest('[data-mp-media]') : null;

        if (!box) {
            return;
        }
        e.preventDefault();

        var input = box.querySelector('[data-mp-media-input]');
        var preview = box.querySelector('[data-mp-media-preview]');
        var removeBtn = box.querySelector('[data-mp-media-remove]');

        function changed() {
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (remove) {
            input.value = '';
            preview.innerHTML = '';
            removeBtn.hidden = true;
            changed();
            return;
        }

        var frame = wp.media({
            title: choose.getAttribute('data-title') || '',
            library: { type: 'image' },
            multiple: false
        });

        frame.on('select', function () {
            var image = frame.state().get('selection').first().toJSON();
            var url = (image.sizes && image.sizes.medium) ? image.sizes.medium.url : image.url;
            input.value = image.id;
            preview.innerHTML = '';
            var img = document.createElement('img');
            img.src = url;
            img.alt = '';
            preview.appendChild(img);
            removeBtn.hidden = false;
            changed();
        });

        frame.open();
    });
})();
