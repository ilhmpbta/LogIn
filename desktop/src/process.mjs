import { spawn } from 'node:child_process';

export function spawnPromise(command, args, options) {
    return new Promise((resolve, reject) => {
        const child = spawn(command, args, {
            ...options,
            stdio: ['ignore', 'pipe', 'pipe'],
        });

        let stderr = '';

        child.stdout?.on('data', () => {});
        child.stderr?.on('data', (chunk) => {
            stderr += chunk.toString();
        });

        child.on('error', reject);
        child.on('close', (code) => {
            if (code === 0) {
                resolve({ code });
                return;
            }

            reject(
                new Error(
                    `${command} ${args.join(' ')} exited with code ${code}: ${stderr.trim()}`,
                ),
            );
        });
    });
}
