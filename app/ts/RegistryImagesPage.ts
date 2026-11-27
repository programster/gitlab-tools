import { RegistryImageManager } from './RegistryImageManager.js';

/*
 * The registry images page's entry module.
 */

let registryImageManager = new RegistryImageManager(document);
void registryImageManager.load();
