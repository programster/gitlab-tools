import { PipelinesMonitor } from './PipelinesMonitor.js';

/*
 * The Pipelines page's entry module.
 */

let pipelinesMonitor = new PipelinesMonitor(document);
pipelinesMonitor.start();
