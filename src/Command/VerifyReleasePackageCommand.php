<?php

declare(strict_types=1);

namespace App\Command;

use App\Entities\Release\ReleaseBundle;
use App\Service\ReleasePackageVerifier;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:updates:verify-package', description: 'Verify a signed release ZIP without extracting it or changing the installation')]
final class VerifyReleasePackageCommand extends Command
{
    public function __construct(
        private readonly ReleasePackageVerifier $verifier,
        private readonly ?ReleaseBundle $bundles = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('package', InputArgument::REQUIRED, 'Path to the downloaded release ZIP, or to the update bundle alone')
            ->addArgument('manifest', InputArgument::OPTIONAL, 'Path to aggregate-release.json (not with the update bundle)')
            ->addArgument('signature', InputArgument::OPTIONAL, 'Path to aggregate-release.json.sig (not with the update bundle)')
            ->setHelp('Checks the trusted Ed25519 signature, configured branch, PHP/extension requirements, package size/SHA-256, ZIP paths, and embedded release identity. No network, extraction, code replacement, or migrations are performed. Configure config/release-signing.pub or updates_signing_public_key independently of the downloaded package.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $files = null;
        try {
            $package = (string) $input->getArgument('package');
            $manifest = $input->getArgument('manifest');
            $signature = $input->getArgument('signature');
            if ($manifest === null && $signature === null && $this->bundles?->isBundle($package)) {
                // The bundle's own files are verified exactly as when given apart.
                $files = $this->bundles->unpack($package, sys_get_temp_dir());
                [$package, $manifest, $signature] = [$files['package'], $files['manifest'], $files['signature']];
            }
            if ($manifest === null || $signature === null) {
                throw new \RuntimeException('Give the release ZIP with aggregate-release.json and aggregate-release.json.sig, or the update bundle alone.');
            }
            $release = $this->verifier->verify($package, (string) $manifest, (string) $signature);
            $io->success('Verified Aggregate '.$release['version'].' from '.$release['branch'].'.');
            $io->text('SHA-256: '.$release['package']['sha256']);
            $io->note('Verification is complete. The installation has not been changed. Follow the release deployment instructions for backups, configuration, migrations, and runtime restarts.');

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            // SymfonyStyle escapes block messages; escaping again adds literal backslashes.
            $io->error($e->getMessage());

            return Command::FAILURE;
        } finally {
            if ($files !== null) {
                array_map('unlink', array_filter($files, 'is_file'));
                @rmdir(dirname($files['package']));
            }
        }
    }
}
