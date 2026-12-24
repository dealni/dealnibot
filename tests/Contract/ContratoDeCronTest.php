<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/** Contrato do wrapper e da documentação das rotinas agendadas. */
final class ContratoDeCronTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../..';

    // --- DADOS DESTE REPOSITÓRIO (a personalização entra só neste bloco) --------
    /** Usuário dos jobs e diretório dos locks. */
    private const SLUG = 'dealnibot';
    // --- FIM DOS DADOS; daqui para baixo o código é canônico --------------------

    private static function ler(string $relativo): string
    {
        $conteudo = file_get_contents(self::RAIZ . '/' . $relativo);
        self::assertIsString($conteudo, "Não foi possível ler {$relativo}.");

        return $conteudo;
    }

    public function testWrapperCarregaAmbienteEResolvePhpELock(): void
    {
        $wrapper = self::ler('scripts/operacao/executar_com_ambiente.sh');

        self::assertStringContainsString('carregar_ambiente_seguro "$environment_file"', $wrapper);
        self::assertStringNotContainsString('source "$environment_file"', $wrapper);
        self::assertStringContainsString('environment_file_seguro()', $wrapper);
        self::assertStringContainsString('! -L "$environment_file"', $wrapper);
        self::assertStringContainsString("'0:root:root:600'", $wrapper);
        // O grupo permitido é o usuário de runtime, que o wrapper lê do próprio
        // bloco de dados: o contrato prende a forma da comparação E o valor de
        // `bot`, em vez de um literal repetido no meio do código canônico.
        self::assertStringContainsString('"0:root:$bot:640"', $wrapper);
        self::assertStringContainsString('bot="' . self::SLUG . '"', $wrapper);
        self::assertStringContainsString("stat -f '%Sg'", $wrapper);
        $guard = strpos($wrapper, 'if ! environment_file_seguro; then');
        $parser = strpos($wrapper, 'source "$script_dir/carregar_ambiente_seguro.sh"');
        self::assertIsInt($guard);
        self::assertIsInt($parser);
        self::assertLessThan($parser, $guard, 'EnvironmentFile deve ser validado antes de carregar o parser.');
        self::assertStringContainsString(
            'scripts/operacao/carregar_ambiente_seguro.sh',
            self::ler('scripts/deploy/deploy.sh'),
        );
        self::assertStringNotContainsString('source "$environment_file"', self::ler('scripts/deploy/deploy_verify.sh'));
        self::assertStringContainsString('php_bin="${PHP85_BIN:-}"', $wrapper);
        self::assertStringContainsString('canonicalizar_caminho_existente "$php_bin"', $wrapper);
        self::assertStringContainsString('php_bin_canonico', $wrapper);
        self::assertStringContainsString('[[ ! -f "$lock_file" || -L "$lock_file" ]]', $wrapper);
        self::assertStringContainsString('canonicalizar_caminho_existente "$lock_file"', $wrapper);
        self::assertStringContainsString('realpath -e -- "$1"', $wrapper);
        self::assertStringContainsString('exec {lock_fd}<>"$lock_file"', $wrapper);
        self::assertStringContainsString('chmod 0600 "$lock_fd_path"', $wrapper);
        self::assertStringContainsString('lock_fd_tem_modo_0600', $wrapper);
        self::assertStringContainsString(
            "stat -L -c '%a' -- \"\$lock_fd_path\"",
            $wrapper,
            'No Linux, stat precisa seguir /proc/<pid>/fd/N até o lock real.',
        );
        self::assertStringContainsString(
            "stat -L -f '%Lp' \"\$lock_fd_path\"",
            $wrapper,
            'No macOS, stat precisa seguir /dev/fd/N até o lock real.',
        );
        self::assertStringContainsString('"$flock_bin" --nonblock "$lock_fd"', $wrapper);
        self::assertStringContainsString('"$flock_bin" --exclusive "$lock_fd"', $wrapper);
    }

    public function testPathSeguroMantemPrefixosHomebrewFixos(): void
    {
        $parser = self::ler('scripts/operacao/carregar_ambiente_seguro.sh');
        $wrapper = self::ler('scripts/operacao/executar_com_ambiente.sh');
        $pathFixo = "'/usr/local/sbin:/opt/homebrew/bin:/opt/homebrew/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin'";

        self::assertStringContainsString("PATH={$pathFixo}", $parser);
        self::assertStringContainsString("export PATH={$pathFixo}", $wrapper);
        self::assertStringNotContainsString('PATH="${PATH', $parser);
        self::assertStringNotContainsString('PATH="${PATH', $wrapper);
    }

    public function testIndiceApontaParaManuaisDeCronEDeFlock(): void
    {
        $documentos = self::ler('docs/REFERENCIAS.md');

        self::assertStringContainsString('https://man7.org/linux/man-pages/man5/crontab.5.html', $documentos);
        self::assertStringContainsString('https://man7.org/linux/man-pages/man1/flock.1.html', $documentos);
        self::assertStringContainsString('https://sources.debian.org/src/cron/', $documentos);
    }

    public function testRunbookExplicaDaemonAmbienteLocksEStdout(): void
    {
        $operacao = self::ler('docs/OPERACAO.md');

        self::assertStringContainsString('systemctl is-active --quiet cron', $operacao);
        self::assertStringContainsString('/var/lib/' . self::SLUG . '/cron', $operacao);
        self::assertStringContainsString('PHP85_BIN', $operacao);
        self::assertStringContainsString('/usr/sbin/sendmail', $operacao);
        self::assertStringContainsString('STDOUT de rotina vai para `/dev/null`', $operacao);
        self::assertStringContainsString('flock', $operacao);
    }
}
