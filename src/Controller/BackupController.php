<?php

namespace Kematjaya\BackupBundle\Controller;

use Kematjaya\BackupBundle\Manager\BackupManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class BackupController extends AbstractController
{
    public function viewBackup(Request $request, BackupManagerInterface $backupManager): Response
    {
        if (isset($this->container) && $this->container->has('parameter_bag')) {
            $bag = $this->container->get('parameter_bag');
            if ($bag instanceof \Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface && $bag->has('backup')) {
                $backupConfig = $bag->get('backup');
                if (is_array($backupConfig) && !empty($backupConfig['security_role'])) {
                    $role = (string) $backupConfig['security_role'];
                    if ($this->container->has('security.authorization_checker')) {
                        $checker = $this->container->get('security.authorization_checker');
                        if (is_object($checker) && method_exists($checker, 'isGranted') && !$checker->isGranted($role)) {
                            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(sprintf('Access denied for role "%s"', $role));
                        }
                    } else {
                        throw new \LogicException('The "security_role" option requires Symfony SecurityBundle to be registered in your application.');
                    }
                }
            }
        }

        $directories = [];
        $path = $request->query->get('q', $request->request->get('q'));
        $basePath = $backupManager->getBackupPath();
        $skipped = [".", ".."];
        if (null !== $path && '' !== $path) {
            $pathStr = (string) $path;
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $pathStr)) {
                throw $this->createNotFoundException(sprintf('Invalid backup path "%s"', $pathStr));
            }

            $realBase = realpath($basePath);
            $realTarget = $realBase === false ? false : realpath($realBase . DIRECTORY_SEPARATOR . $pathStr);
            if ($realTarget === false || !is_dir($realTarget) || !str_starts_with($realTarget, $realBase . DIRECTORY_SEPARATOR)) {
                throw $this->createNotFoundException(sprintf('Invalid backup path "%s"', $pathStr));
            }

            $zipFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'backup-' . bin2hex(random_bytes(8)) . '.zip';
            $zip = new \ZipArchive();
            if ($zip->open($zipFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Failed to create zip archive.');
            }

            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($realTarget, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($files as $file) {
                if ($file->isDir()) {
                    continue;
                }

                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($realTarget) + 1);
                $zip->addFile($filePath, $relativePath);
            }

            $zip->close();

            $response = new BinaryFileResponse($zipFile);
            $response->setContentDisposition(
                ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                basename($zipFile)
            );

            $response->deleteFileAfterSend();

            return $response;
        }

        if (is_dir($basePath)) {
            $entries = scandir($basePath, SCANDIR_SORT_DESCENDING);
            if (false !== $entries) {
                foreach ($entries as $content) {
                    if (in_array($content, $skipped, true)) {
                        continue;
                    }

                    $isDir = is_dir($basePath . DIRECTORY_SEPARATOR . $content);
                    if (!$isDir) {
                        continue;
                    }

                    $directories[] = [
                        "name" => $content,
                        "path" => $content,
                    ];
                }
            }
        }

        return $this->render("@Backup/view-backup.html.twig", [
            "directories" => $directories,
        ]);
    }
}
