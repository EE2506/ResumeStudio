function decodeBase64(value: string) {
    return Uint8Array.from(atob(value), (character) => character.charCodeAt(0));
}

export async function createDraftCipher(hexKey: string) {
    if (!window.crypto?.subtle) {
        return null;
    }

    const bytes = Uint8Array.from(hexKey.match(/.{2}/g) ?? [], (pair) =>
        Number.parseInt(pair, 16),
    );
    const key = await window.crypto.subtle.importKey(
        'raw',
        bytes,
        'AES-GCM',
        false,
        ['encrypt', 'decrypt'],
    );

    return {
        async seal(value: string) {
            const iv = window.crypto.getRandomValues(new Uint8Array(12));
            const encrypted = await window.crypto.subtle.encrypt(
                { name: 'AES-GCM', iv },
                key,
                new TextEncoder().encode(value),
            );
            let payload = '';
            for (const byte of iv) {
                payload += String.fromCharCode(byte);
            }
            for (const byte of new Uint8Array(encrypted)) {
                payload += String.fromCharCode(byte);
            }

            return btoa(payload);
        },
        async open(value: string) {
            const payload = decodeBase64(value);
            const decrypted = await window.crypto.subtle.decrypt(
                { name: 'AES-GCM', iv: payload.slice(0, 12) },
                key,
                payload.slice(12),
            );

            return new TextDecoder().decode(decrypted);
        },
    };
}
