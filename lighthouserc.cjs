const baseURL = process.env.BASE_URL || 'http://127.0.0.1:8080';

module.exports = {
    ci: {
        collect: {
            url: ['/index.php', '/shop.php', '/product.php'].map((path) => new URL(path, baseURL).href),
            numberOfRuns: 1,
            settings: {
                preset: 'desktop',
            },
        },
        assert: {
            assertions: {
                'categories:performance': ['warn', { minScore: 0.6 }],
                'categories:accessibility': ['warn', { minScore: 0.7 }],
                'categories:best-practices': ['warn', { minScore: 0.8 }],
                'categories:seo': ['warn', { minScore: 0.8 }],
            },
        },
        upload: {
            target: 'temporary-public-storage',
        },
    },
};
