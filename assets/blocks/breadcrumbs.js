(function (blocks, element, ServerSideRender, i18n) {
    'use strict';

    var el = element.createElement;
    var __ = i18n.__;

    blocks.registerBlockType('keel/breadcrumbs', {
        apiVersion: 3,
        title: __('Breadcrumbs', 'keel-speed-security'),
        description: __('Shows where the visitor is: Home › Section › Page.', 'keel-speed-security'),
        icon: 'arrow-right-alt2',
        category: 'theme',
        supports: { html: false, className: true },
        attributes: { className: { type: 'string' } },
        edit: function (props) {
            return el('div', { className: 'keel-breadcrumbs-preview' },
                el(ServerSideRender, { block: 'keel/breadcrumbs', attributes: props.attributes })
            );
        },
        save: function () {
            return null; // Rendered on the server.
        }
    });
})(window.wp.blocks, window.wp.element, window.wp.serverSideRender, window.wp.i18n);
