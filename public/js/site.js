// Public-site enhancements live here; navigation and quote forms are standard Laravel routes.
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-scroll-top]');
    if (link) window.scrollTo({ top: 0, behavior: 'smooth' });
});
