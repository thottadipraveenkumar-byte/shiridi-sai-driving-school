import { Head } from '@inertiajs/react';

export default function SeoHead({
    title,
    description,
    canonicalUrl,
    siteName = 'Sri Shiridi Sai Driving School',
    type = 'website',
    schema = null,
}) {
    const schemas = Array.isArray(schema) ? schema : schema ? [schema] : [];

    return (
        <Head title={title}>
            {description && <meta head-key="description" name="description" content={description} />}
            {canonicalUrl && <link head-key="canonical" rel="canonical" href={canonicalUrl} />}
            <meta head-key="og:site_name" property="og:site_name" content={siteName} />
            <meta head-key="og:type" property="og:type" content={type} />
            <meta head-key="og:title" property="og:title" content={title ? `${title} | ${siteName}` : siteName} />
            {description && <meta head-key="og:description" property="og:description" content={description} />}
            {canonicalUrl && <meta head-key="og:url" property="og:url" content={canonicalUrl} />}
            <meta head-key="twitter:card" name="twitter:card" content="summary" />
            <meta head-key="twitter:title" name="twitter:title" content={title ? `${title} | ${siteName}` : siteName} />
            {description && <meta head-key="twitter:description" name="twitter:description" content={description} />}
            {schemas.map((item, idx) => (
                <script
                    key={idx}
                    head-key={`ld-json-${idx}`}
                    type="application/ld+json"
                >
                    {JSON.stringify(item)}
                </script>
            ))}
        </Head>
    );
}
