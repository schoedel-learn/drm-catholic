/**
 * Copy text to clipboard with fallback for non-HTTPS local dev origins (e.g., http://drm-catholic.test).
 */
export async function copyToClipboard(text) {
    if (!text || typeof window === 'undefined') return false;

    if (navigator?.clipboard?.writeText && window.isSecureContext) {
        await navigator.clipboard.writeText(text);
        return true;
    }

    const textarea = document.createElement('textarea');
    textarea.value = String(text);
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.left = '-9999px';
    document.body.appendChild(textarea);
    textarea.select();
    const copied = document.execCommand('copy');
    document.body.removeChild(textarea);
    return copied;
}
