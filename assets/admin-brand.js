(() => {
    'use strict';
    const insert = () => {
        const template = document.getElementById('apolvema-list-brand');
        const heading = document.querySelector('#wpbody-content > .wrap > h1');
        if (template && heading && !document.querySelector('.apollo-admin-list-brand')) {
            heading.before(template.content.cloneNode(true));
        }
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', insert, { once: true });
    } else {
        insert();
    }
})();
