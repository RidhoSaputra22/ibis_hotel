<script>
    (() => {
        if (window.sendEscPosThermalReceipt) return;

        const serial = navigator.serial;
        const spp = '00001101-0000-1000-8000-00805f9b34fb';
        let permittedPorts = [];

        if (serial) {
            serial.getPorts().then((ports) => {
                permittedPorts = ports;
            }).catch(() => {});
        }

        const printerText = (value) => String(value ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^\x20-\x7E]/g, '?');

        const wrapText = (value, columns) => {
            const words = printerText(value).trim().split(/\s+/).filter(Boolean);
            const lines = [];
            let line = '';

            for (const word of words) {
                if (word.length > columns) {
                    if (line) lines.push(line);
                    line = '';
                    for (let index = 0; index < word.length; index += columns) {
                        lines.push(word.slice(index, index + columns));
                    }
                } else if (line && line.length + word.length + 1 > columns) {
                    lines.push(line);
                    line = word;
                } else {
                    line = line ? `${line} ${word}` : word;
                }
            }

            if (line) lines.push(line);
            return lines;
        };

        window.sendEscPosThermalReceipt = async ({ brand, title, lines }, columns = 42) => {
            if (!serial || !window.isSecureContext) {
                throw new Error('Perlu browser Web Serial dan HTTPS.');
            }

            columns = Number(columns) === 32 ? 32 : 42;
            const portRequest = permittedPorts.length === 1
                ? Promise.resolve(permittedPorts[0])
                : serial.requestPort({
                    filters: [{ bluetoothServiceClassId: spp }],
                    allowedBluetoothServiceClassIds: [spp],
                });
            const port = await portRequest;
            permittedPorts = [port];

            const encoder = new TextEncoder();
            const chunks = [Uint8Array.of(0x1b, 0x40)];
            const command = (...bytes) => chunks.push(Uint8Array.from(bytes));
            const line = (value = '') => chunks.push(encoder.encode(`${value}\n`));
            const wrapped = (value) => wrapText(value, columns).forEach(line);

            command(0x1b, 0x61, 1, 0x1b, 0x45, 1);
            wrapped(brand);
            wrapped(title);
            command(0x1b, 0x45, 0, 0x1b, 0x61, 0);
            line('-'.repeat(columns));
            lines.forEach((text) => text === '' ? line() : wrapped(text));
            line();
            line();
            line();

            const output = new Uint8Array(chunks.reduce((size, chunk) => size + chunk.length, 0));
            let offset = 0;
            chunks.forEach((chunk) => {
                output.set(chunk, offset);
                offset += chunk.length;
            });

            try {
                if (!port.readable || !port.writable) {
                    await port.open({ baudRate: 9600 });
                }

                const writer = port.writable.getWriter();
                try {
                    await writer.write(output);
                } finally {
                    writer.releaseLock();
                }
            } catch (error) {
                permittedPorts = [];
                throw error;
            } finally {
                if (port.readable && port.writable) {
                    try {
                        await port.close();
                    } catch {}
                }
            }
        };
    })();
</script>
